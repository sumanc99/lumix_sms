<?php

use App\Models\AcademicSession;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;

/**
 * A school may run any number of departments' CBTs at once - each department
 * runs its own exam independently. The only thing still guarded is a race on
 * one specific CBT record (see CbtTest::withLifecycleLock()), not cross-CBT
 * blocking.
 */
function draftCbt(School $school, string $code, string $title): CbtTest
{
    $session = AcademicSession::currentFor($school->id) ?? AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'code' => $code]);
    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => $title, 'status' => 'draft']);
    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => 'mcq', 'marks' => 1, 'order' => 0]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => true]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => false]);

    return $cbt->fresh();
}

function examOfficerFor(School $school): User
{
    return User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);
}

it('lets several departments\' CBTs be live in the same school at the same time', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = draftCbt($school, 'CSC201', 'Mid CSC');
    $second = draftCbt($school, 'MTH201', 'Mid MTH');
    $third = draftCbt($school, 'PHY201', 'Mid PHY');

    $first->publish($officer);
    $second->publish($officer);
    $third->publish($officer);

    expect($first->fresh()->status)->toBe('live')
        ->and($second->fresh()->status)->toBe('live')
        ->and($third->fresh()->status)->toBe('live');
});

it('lets a closed CBT be reopened even while other CBTs of the school are live', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = draftCbt($school, 'CSC201', 'Mid CSC');
    $second = draftCbt($school, 'MTH201', 'Mid MTH');

    $first->publish($officer);
    $first->fresh()->close($officer);
    $second->publish($officer);

    $first->fresh()->reopen($officer, 'Missed by one student');

    expect($first->fresh()->status)->toBe('live')
        ->and($second->fresh()->status)->toBe('live');
});
