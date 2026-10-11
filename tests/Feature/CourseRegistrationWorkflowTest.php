<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\LevelSeeder;

function registrationScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);

    // same programme for both - this scenario is about level/department
    // eligibility, not the programme split, and a mismatch here would make
    // $otherDepartment's courses wrongly invisible to $department's student
    $department = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']);
    $otherDepartment = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'level' => '200L',
    ]);

    $course = fn (Department $d, string $level, array $extra = []) => Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $d->id,
        'level_code' => $level,
        'semester' => 'first',
        ...$extra,
    ]);

    return [
        'student' => $student,
        'session' => $session,
        'submission' => CourseRegistrationSubmission::forStudent($student, $session),
        'course' => $course,
        'department' => $department,
        'otherDepartment' => $otherDepartment,
        'school' => $school,
    ];
}

it('allocates the department\'s core courses for the student\'s level and semester only', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d, 'otherDepartment' => $od] = registrationScenario();

    $core = $course($d, '200L');
    $course($d, '200L', ['is_elective' => true]);      // elective: not allocated
    $course($d, '300L');                               // other level
    $course($d, '200L', ['semester' => 'second']);     // other semester
    $course($od, '200L');                              // other department

    expect($submission->allocateCoreCourses())->toBe(1)
        ->and($submission->allocateCoreCourses())->toBe(0);

    $registration = $submission->registrations()->sole();

    expect($registration->course_id)->toBe($core->id)
        ->and($registration->source)->toBe('allocated')
        ->and($registration->is_carryover)->toBeFalse()
        ->and($registration->student_level_code)->toBe('200L')
        ->and($registration->course_level_code)->toBe('200L');
});

it('offers own and lower level courses from any department, never higher ones', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d, 'otherDepartment' => $od, 'school' => $school] = registrationScenario();

    $own = $course($od, '200L');
    $carry = $course($d, '100L');
    $course($d, '300L');
    Course::factory()->create(['school_id' => School::factory()->create()->id, 'level_code' => null]);

    expect($submission->eligibleCourses()->pluck('id')->all())->toEqualCanonicalizing([$own->id, $carry->id]);

    $registration = $submission->addCourse($carry);

    expect($registration->is_carryover)->toBeTrue()
        ->and($registration->source)->toBe('self')
        ->and($registration->course_level_code)->toBe('100L')
        ->and($registration->student_level_code)->toBe('200L')
        ->and($submission->addCourse($own)->is_carryover)->toBeFalse();
});

it('rejects courses that are not eligible', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d] = registrationScenario();

    $higher = $course($d, '300L');
    $registered = $course($d, '200L');
    $submission->addCourse($registered);

    expect(fn () => $submission->addCourse($higher))->toThrow(DomainException::class)
        ->and(fn () => $submission->addCourse($registered))->toThrow(DomainException::class);
});

it('keeps allocated courses but lets a student remove the ones they added', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d] = registrationScenario();

    $course($d, '200L');
    $extra = $course($d, '100L');
    $submission->allocateCoreCourses();
    $added = $submission->addCourse($extra);
    $allocated = $submission->registrations()->where('source', 'allocated')->sole();

    expect(fn () => $submission->removeCourse($allocated))->toThrow(DomainException::class);

    $submission->removeCourse($added);

    expect($submission->registrations()->count())->toBe(1);
});

it('submits, then approves the whole list and locks it', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d, 'school' => $school] = registrationScenario();
    $admin = User::factory()->create(['school_id' => $school->id, 'department_id' => $d->id]);

    expect(fn () => $submission->submit())->toThrow(DomainException::class); // empty list

    $course($d, '200L');
    $submission->allocateCoreCourses();
    $submission->addCourse($course($d, '100L'));
    $submission->submit();

    expect($submission->status)->toBe('submitted')
        ->and(fn () => $submission->addCourse($course($d, '200L')))->toThrow(DomainException::class);

    $submission->approve($admin);

    expect($submission->fresh()->status)->toBe('approved')
        ->and($submission->registrations()->where('status', 'approved')->count())->toBe(2)
        ->and($submission->registrations()->where('approved_by', $admin->id)->count())->toBe(2)
        ->and(fn () => $submission->approve($admin))->toThrow(DomainException::class);
});

it('sends a rejected list back to the student, who can edit and resubmit', function () {
    ['submission' => $submission, 'course' => $course, 'department' => $d, 'school' => $school] = registrationScenario();
    $admin = User::factory()->create(['school_id' => $school->id, 'department_id' => $d->id]);

    $submission->addCourse($course($d, '200L'));
    $submission->submit();
    $submission->reject($admin, 'Missing a core course.');

    expect($submission->status)->toBe('rejected')
        ->and($submission->rejection_reason)->toBe('Missing a core course.')
        ->and($submission->registrations()->where('status', 'pending')->count())->toBe(1);

    $submission->addCourse($course($d, '200L'));
    $submission->submit();

    expect($submission->fresh()->status)->toBe('submitted')
        ->and($submission->rejection_reason)->toBeNull();
});

it('cannot register a student without a level', function () {
    ['submission' => $submission, 'student' => $student, 'course' => $course, 'department' => $d] = registrationScenario();
    $student->update(['level' => null]);
    $course($d, '200L');

    expect($submission->fresh()->allocateCoreCourses())->toBe(0)
        ->and($submission->fresh()->eligibleCourses()->count())->toBe(0);
});
