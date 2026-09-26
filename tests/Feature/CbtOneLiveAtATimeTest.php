<?php

use App\Models\AcademicSession;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Role;
use App\Models\School;
use App\Models\User;

/**
 * A school may run any number of departments' CBTs at once - each department
 * runs its own exam independently. The only thing still guarded is a race on
 * one specific CBT record (see CbtTest::whileGoingLive()), not cross-CBT
 * blocking.
 */
function pendingCbt(School $school, string $code, string $title): CbtTest
{
    $session = AcademicSession::currentFor($school->id) ?? AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'code' => $code]);
    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => $title, 'status' => 'draft']);
    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => 'mcq', 'marks' => 1, 'order' => 0]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => true]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => false]);
    $cbt->submitForReview();

    return $cbt->fresh();
}

function examOfficerFor(School $school): User
{
    return tap(User::factory()->create(['school_id' => $school->id]), fn (User $u) => $u->roles()->attach(Role::firstOrCreate(['name' => 'Exam Officer'])));
}

it('lets several departments\' CBTs be live in the same school at the same time', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = pendingCbt($school, 'CSC201', 'Mid CSC');
    $second = pendingCbt($school, 'MTH201', 'Mid MTH');
    $third = pendingCbt($school, 'PHY201', 'Mid PHY');

    $first->approve($officer);
    $second->approve($officer);
    $third->approve($officer);

    expect($first->fresh()->status)->toBe('live')
        ->and($second->fresh()->status)->toBe('live')
        ->and($third->fresh()->status)->toBe('live');
});

it('lets a closed CBT be reopened even while other CBTs of the school are live', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = pendingCbt($school, 'CSC201', 'Mid CSC');
    $second = pendingCbt($school, 'MTH201', 'Mid MTH');

    $first->approve($officer);
    $first->fresh()->close($officer);
    $second->approve($officer);

    $first->fresh()->reopen($officer, 'Missed by one student');

    expect($first->fresh()->status)->toBe('live')
        ->and($second->fresh()->status)->toBe('live');
});
