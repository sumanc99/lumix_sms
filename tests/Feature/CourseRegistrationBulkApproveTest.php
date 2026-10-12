<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\DB;

function bulkApproveScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $department = Department::factory()->create(['school_id' => $school->id]);
    $otherDepartment = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $department->faculty_id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);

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

    return compact('school', 'department', 'otherDepartment', 'session', 'admin', 'course', 'student');
}

it('approves only pending registrations of submitted lists in this department, level, session and school', function () {
    ['school' => $school, 'department' => $d, 'otherDepartment' => $od, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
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

    $result = CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session);

    expect($result)->toBe(['registrations' => 2, 'students' => 1, 'completed' => 1]);

    foreach ([$draft, $rejected, $otherLevel, $otherDept, $otherSession, $foreignStudent] as $untouched) {
        expect(CourseRegistration::where('student_id', $untouched->id)->where('status', '!=', 'pending')->exists())->toBeFalse();
    }

    expect(CourseRegistration::where('student_id', $target->id)->where('status', 'approved')->where('approved_by', $admin->id)->count())->toBe(2)
        ->and(CourseRegistrationSubmission::where('student_id', $target->id)->value('status'))->toBe('approved')
        ->and(CourseRegistrationSubmission::where('student_id', $draft->id)->value('status'))->toBe('draft')
        ->and(CourseRegistrationSubmission::where('student_id', $rejected->id)->value('status'))->toBe('rejected')
        ->and(CourseRegistrationSubmission::where('student_id', $foreignStudent->id)->value('status'))->toBe('submitted');
});

it('approves only the selected courses and keeps partly approved lists submitted', function () {
    ['department' => $d, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($d);
    $c3 = $course($d);

    $both = $student($d, '200L', [$c1, $c2]);
    $onlyOne = $student($d, '200L', [$c1]);

    $result = CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session, [$c1->id]);

    expect($result)->toBe(['registrations' => 2, 'students' => 2, 'completed' => 1])
        ->and(CourseRegistration::where('student_id', $both->id)->where('course_id', $c1->id)->value('status'))->toBe('approved')
        ->and(CourseRegistration::where('student_id', $both->id)->where('course_id', $c2->id)->value('status'))->toBe('pending')
        ->and(CourseRegistrationSubmission::where('student_id', $both->id)->value('status'))->toBe('submitted')
        ->and(CourseRegistrationSubmission::where('student_id', $onlyOne->id)->value('status'))->toBe('approved');

    // approving the rest completes the partly approved list; a course nobody registered changes nothing
    expect(CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session, [$c3->id])['registrations'])->toBe(0);
    CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session);

    expect(CourseRegistrationSubmission::where('student_id', $both->id)->value('status'))->toBe('approved');
});

it('never changes rows that are already approved or rejected', function () {
    ['department' => $d, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($d);
    $c3 = $course($d);
    $earlier = User::factory()->create();
    $s = $student($d, '200L', [$c1, $c2, $c3]);

    CourseRegistration::where('student_id', $s->id)->where('course_id', $c1->id)->update(['status' => 'approved', 'approved_by' => $earlier->id, 'approved_at' => now()->subDay()]);
    CourseRegistration::where('student_id', $s->id)->where('course_id', $c2->id)->update(['status' => 'rejected']);

    $result = CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session);

    expect($result['registrations'])->toBe(1)
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c1->id)->value('approved_by'))->toBe($earlier->id)
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c2->id)->value('status'))->toBe('rejected')
        ->and(CourseRegistration::where('student_id', $s->id)->where('course_id', $c3->id)->value('approved_by'))->toBe($admin->id);
});

it('uses a fixed number of queries however many students there are', function () {
    ['department' => $d, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $courses = [$course($d), $course($d), $course($d)];

    foreach (range(1, 40) as $ignored) {
        $student($d, '200L', $courses);
    }

    DB::enableQueryLog();
    $result = CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($result)->toBe(['registrations' => 120, 'students' => 40, 'completed' => 40])
        ->and($queries)->toBeLessThanOrEqual(8);
});

it('refuses a session from another school', function () {
    ['department' => $d, 'admin' => $admin] = bulkApproveScenario();
    $foreign = AcademicSession::factory()->current()->create();

    expect(fn () => CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $foreign))->toThrow(DomainException::class);
});

it('lets the Admin of the department\'s school bulk approve it, not an Admin of another school', function () {
    ['department' => $d, 'otherDepartment' => $od, 'admin' => $admin] = bulkApproveScenario();
    $foreignAdmin = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);

    $can = fn (User $u, Department $dept) => $u->can('bulkApprove', [CourseRegistrationSubmission::class, $dept]);

    expect($can($admin, $d))->toBeTrue()
        ->and($can($admin, $od))->toBeTrue()
        ->and($can($foreignAdmin, $d))->toBeFalse();
});

it('approves every level of the department when none is given', function () {
    ['department' => $d, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d, '100L');
    $c2 = $course($d, '200L');

    $level100 = $student($d, '100L', [$c1]);
    $level200 = $student($d, '200L', [$c2]);

    $result = CourseRegistrationSubmission::bulkApprove($admin, $d, null, $session);

    expect($result)->toBe(['registrations' => 2, 'students' => 2, 'completed' => 2])
        ->and(CourseRegistrationSubmission::where('student_id', $level100->id)->value('status'))->toBe('approved')
        ->and(CourseRegistrationSubmission::where('student_id', $level200->id)->value('status'))->toBe('approved');
});

it('approves every department of a faculty in one call', function () {
    ['school' => $school, 'department' => $d, 'otherDepartment' => $od, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c1 = $course($d);
    $c2 = $course($od);

    $inFirst = $student($d, '200L', [$c1]);
    $inOther = $student($od, '200L', [$c2]);

    $elsewhereFaculty = Department::factory()->create(['school_id' => $school->id]);
    $c3 = $course($elsewhereFaculty);
    $untouched = $student($elsewhereFaculty, '200L', [$c3]);

    $result = CourseRegistrationSubmission::bulkApproveForFaculty($admin, $d->faculty, $session);

    expect($result)->toBe(['registrations' => 2, 'students' => 2, 'completed' => 2])
        ->and(CourseRegistrationSubmission::where('student_id', $inFirst->id)->value('status'))->toBe('approved')
        ->and(CourseRegistrationSubmission::where('student_id', $inOther->id)->value('status'))->toBe('approved')
        ->and(CourseRegistrationSubmission::where('student_id', $untouched->id)->value('status'))->toBe('submitted');
});

it('refuses a faculty-wide session from another school', function () {
    ['department' => $d, 'admin' => $admin] = bulkApproveScenario();
    $foreign = AcademicSession::factory()->current()->create();

    expect(fn () => CourseRegistrationSubmission::bulkApproveForFaculty($admin, $d->faculty, $foreign))->toThrow(DomainException::class);
});

it('lets the Admin of the faculty\'s school bulk approve it, not an Admin of another school', function () {
    ['department' => $d, 'admin' => $admin] = bulkApproveScenario();
    $foreignAdmin = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);

    $can = fn (User $u, Faculty $faculty) => $u->can('bulkApproveFaculty', [CourseRegistrationSubmission::class, $faculty]);

    expect($can($admin, $d->faculty))->toBeTrue()
        ->and($can($foreignAdmin, $d->faculty))->toBeFalse();
});

it('does not let a student remove a course that has already been approved', function () {
    ['department' => $d, 'session' => $session, 'admin' => $admin, 'course' => $course, 'student' => $student] = bulkApproveScenario();
    $c = $course($d);
    $s = $student($d, '200L', [$c]);
    CourseRegistration::where('student_id', $s->id)->update(['source' => 'self']);
    $submission = CourseRegistrationSubmission::where('student_id', $s->id)->first();

    CourseRegistrationSubmission::bulkApprove($admin, $d, '200L', $session);
    $submission->update(['status' => 'rejected']);

    expect(fn () => $submission->fresh()->removeCourse(CourseRegistration::where('student_id', $s->id)->first()))->toThrow(DomainException::class);
});
