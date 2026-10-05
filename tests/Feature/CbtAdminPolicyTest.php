<?php

use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Support\Facades\Gate;

/**
 * An Admin can run the whole CBT lifecycle alone - write it, submit it,
 * review/approve it, close it, reopen it, download its scores - with no
 * Lecturer or Exam Officer involved. Lecturers and the Exam Officer keep
 * their existing access on top of that (covered by the other CBT tests).
 */
function adminCbtScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'level_code' => '200L']);

    $admin = User::factory()->create(['school_id' => $school->id]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'Admin']));

    $foreignAdmin = User::factory()->create(['school_id' => School::factory()->create()->id]);
    $foreignAdmin->roles()->attach(Role::firstWhere('name', 'Admin'));

    return compact('school', 'session', 'course', 'admin', 'foreignAdmin');
}

it('lets the Admin write, submit, review, close and reopen a CBT of their own school with no lecturer or exam officer', function () {
    ['session' => $session, 'course' => $course, 'admin' => $admin] = adminCbtScenario();

    expect(Gate::forUser($admin)->allows('create', CbtTest::class))->toBeTrue();

    $draft = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'created_by' => $admin->id, 'status' => 'draft',
    ]);

    expect(Gate::forUser($admin)->allows('update', $draft))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('submit', $draft))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reschedule', $draft))->toBeFalse();   // the normal form covers a draft

    $pending = tap($draft)->update(['status' => 'pending_review']);

    expect(Gate::forUser($admin)->allows('review', $pending))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reschedule', $pending))->toBeTrue();

    $live = tap($pending)->update(['status' => 'live']);

    expect(Gate::forUser($admin)->allows('close', $live))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reschedule', $live))->toBeTrue();

    $closed = tap($live)->update(['status' => 'closed']);

    expect(Gate::forUser($admin)->allows('downloadScores', $closed))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reopen', $closed))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reschedule', $closed))->toBeTrue();
});

it('does not let an Admin of another school touch this CBT', function () {
    ['session' => $session, 'course' => $course, 'foreignAdmin' => $foreignAdmin] = adminCbtScenario();

    $cbt = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'status' => 'pending_review',
    ]);

    expect(Gate::forUser($foreignAdmin)->allows('view', $cbt))->toBeFalse()
        ->and(Gate::forUser($foreignAdmin)->allows('review', $cbt))->toBeFalse()
        ->and(Gate::forUser($foreignAdmin)->allows('reschedule', $cbt))->toBeFalse();
});
