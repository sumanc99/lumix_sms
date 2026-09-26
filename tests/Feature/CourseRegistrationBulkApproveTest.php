<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\DB;

function bulkApproveScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $department = Department::factory()->create(['school_id' => $school->id]);
    $otherDepartment = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $hod = User::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    $hod->roles()->attach(Role::firstOrCreate(['name' => 'HOD']));

    $course = fn (Department $d, string $level = '200L') => Course::factory()->create([
        'school_id' => $school->id, 'department_id' => $d->id, 'level_code' => $level,
    ]);

    // a student with a list of the given courses in the given state
    $student = function (Department $d, string $level, array $courses, string $status = 'submitted', ?AcademicSession $in = null) use ($school, $session): Student {
        $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $d->id, 'level' => $level]);
        $in ??= $session;

        foreach ($courses as $c) {
            CourseRegistration::factory()->create(['student_id' => $student->id, 'course_id' => $c->id, 'academic_session_id' => $in->id, 'status' => 'pending']);
        }

        CourseRegistrationSubmission::factory()->create(['student_id' => $student->id, 'academic_session_id' => $in->id, 'status' => $status]);

        return $student;
    };

    return compact('school', 'department', 'otherDepartment', 'session', 'hod', 'course', 'student');
}

it('approves only pending registrations of submitted lists in this department, level, session and school', function () {
    ['school' => $school, 'department' => $d, 'otherDepartment' => $od, 'session' => $session, 'hod' => $hod, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($d);

    $target = $student($d, '200L', [$c1, $c2]);
    $draft = $student($d, '200L', [$c1], 'draft');
    $rejected = $student($d, '200L', [$c1], 'rejected');
    $otherLevel = $student($d, '300L', [$c1]);
    $otherDept = $student($od, '200L', [$course($od)]);
    $otherSession = $student($d, '200L', [$c1], 'submitted', AcademicSession::factory()->create(['school_id' => $school->id]));
    $foreignSchool = School::factory()->create();
    LevelSeeder::seedSchool($foreignSchool);
    $foreignStudent = Student::factory()->create(['school_id' => $foreignSchool->id, 'department_id' => $d->id, 'level' => '200L']);
    CourseRegistration::factory()->create(['student_id' => $foreignStudent->id, 'course_id' => $c1->id, 'academic_session_id' => $session->id, 'status' => 'pending']);
    CourseRegistrationSubmission::factory()->create(['student_id' => $foreignStudent->id, 'academic_session_id' => $session->id, 'status' => 'submitted']);

    $result = CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session);

    expect($result)->toBe(['registrations' => 2, 'students' => 1, 'completed' => 1]);

    foreach ([$draft, $rejected, $otherLevel, $otherDept, $otherSession, $foreignStudent] as $untouched) {
        expect(CourseRegistration::where('student_id', $untouched->id)->where('status', '!=', 'pending')->exists())->toBeFalse();
    }

    expect(CourseRegistration::where('student_id', $target->id)->where('status', 'approved')->where('approved_by', $hod->id)->count())->toBe(2)
        ->and(CourseRegistrationSubmission::where('student_id', $target->id)->value('status'))->toBe('approved')
        ->and(CourseRegistrationSubmission::where('student_id', $draft->id)->value('status'))->toBe('draft')
        ->and(CourseRegistrationSubmission::where('student_id', $rejected->id)->value('status'))->toBe('rejected')
        ->and(CourseRegistrationSubmission::where('student_id', $foreignStudent->id)->value('status'))->toBe('submitted');
});

it('approves only the selected courses and keeps partly approved lists submitted', function () {
    ['department' => $d, 'session' => $session, 'hod' => $hod, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($d);
    $c3 = $course($d);

    $both = $student($d, '200L', [$c1, $c2]);
    $onlyOne = $student($d, '200L', [$c1]);

    $result = CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session, [$c1->id]);

    expect($result)->toBe(['registrations' => 2, 'students' => 2, 'completed' => 1])
        ->and(CourseRegistration::where('student_id', $both->id)->where('course_id', $c1->id)->value('status'))->toBe('approved')
        ->and(CourseRegistration::where('student_id', $both->id)->where('course_id', $c2->id)->value('status'))->toBe('pending')
        ->and(CourseRegistrationSubmission::where('student_id', $both->id)->value('status'))->toBe('submitted')
        ->and(CourseRegistrationSubmission::where('student_id', $onlyOne->id)->value('status'))->toBe('approved');

    // approving the rest completes the partly approved list; a course nobody registered changes nothing
    expect(CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session, [$c3->id])['registrations'])->toBe(0);
    CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session);

    expect(CourseRegistrationSubmission::where('student_id', $both->id)->value('status'))->toBe('approved');
});

it('never changes rows that are already approved or rejected', function () {
    ['department' => $d, 'session' => $session, 'hod' => $hod, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($d);
    $c3 = $course($d);
    $earlier = User::factory()->create();
    $s = $student($d, '200L', [$c1, $c2, $c3]);

    CourseRegistration::where('student_id', $s->id)->where('course_id', $c1->id)->update(['status' => 'approved', 'approved_by' => $earlier->id, 'approved_at' => now()->subDay()]);
    CourseRegistration::where('student_id', $s->id)->where('course_id', $c2->id)->update(['status' => 'rejected']);

    $result = CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session);

    expect($result['registrations'])->toBe(1)
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c1->id)->value('approved_by'))->toBe($earlier->id)
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c2->id)->value('status'))->toBe('rejected')
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c3->id)->value('approved_by'))->toBe($hod->id);
});

it('uses a fixed number of queries however many students there are', function () {
    ['department' => $d, 'session' => $session, 'hod' => $hod, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $courses = [$course($d), $course($d), $course($d)];

    foreach (range(1, 40) as $ignored) {
        $student($d, '200L', $courses);
    }

    DB::enableQueryLog();
    $result = CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($result)->toBe(['registrations' => 120, 'students' => 40, 'completed' => 40])
        ->and($queries)->toBeLessThanOrEqual(8);
});

it('refuses a session from another school', function () {
    ['department' => $d, 'hod' => $hod] = bulkApproveScenario();
    $foreign = AcademicSession::factory()->current()->create();

    expect(fn () => CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $foreign))->toThrow(DomainException::class);
});

it('lets the HOD of the department, or the Admin of its school, bulk approve it', function () {
    ['school' => $school, 'department' => $d, 'otherDepartment' => $od, 'hod' => $hod] = bulkApproveScenario();
    $admin = User::factory()->create(['school_id' => $school->id]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'Admin']));
    $foreignAdmin = User::factory()->create(['school_id' => School::factory()->create()->id]);
    $foreignAdmin->roles()->attach(Role::firstWhere('name', 'Admin'));
    $foreignHod = User::factory()->create(['school_id' => School::factory()->create()->id, 'department_id' => $d->id]);
    $foreignHod->roles()->attach(Role::firstWhere('name', 'HOD'));

    $can = fn (User $u, Department $dept) => $u->can('bulkApprove', [CourseRegistrationSubmission::class, $dept]);

    expect($can($hod, $d))->toBeTrue()
        ->and($can($hod, $od))->toBeFalse()
        ->and($can($admin, $d))->toBeTrue()
        ->and($can($admin, $od))->toBeTrue()
        ->and($can($foreignAdmin, $d))->toBeFalse()
        ->and($can($foreignHod, $d))->toBeFalse();
});

it('does not let a student remove a course that has already been approved', function () {
    ['department' => $d, 'session' => $session, 'hod' => $hod, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c = $course($d);
    $s = $student($d, '200L', [$c]);
    CourseRegistration::where('student_id', $s->id)->update(['source' => 'self']);
    $submission = CourseRegistrationSubmission::where('student_id', $s->id)->first();

    CourseRegistrationSubmission::bulkApprove($hod, $d, '200L', $session);
    $submission->update(['status' => 'rejected']);

    expect(fn () => $submission->fresh()->removeCourse(CourseRegistration::where('student_id', $s->id)->first()))->toThrow(DomainException::class);
});
