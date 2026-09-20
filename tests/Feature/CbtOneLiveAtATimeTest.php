<?php

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Role;
use App\Models\School;
use App\Models\User;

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

it('will not approve a CBT while another one is live, and says which to close', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = pendingCbt($school, 'CSC201', 'Mid CSC');
    $second = pendingCbt($school, 'MTH201', 'Mid MTH');

    $first->approve($officer);

    expect(fn () => $second->approve($officer))->toThrow(DomainException::class, 'Another CBT is still live: "Mid CSC" (CSC201)')
        ->and(fn () => $second->approve($officer))->toThrow(DomainException::class, 'close it first');

    $second->refresh();

    // nothing half-done: still waiting for review, no assessment, no approval in its history
    expect($second->status)->toBe('pending_review')->and($second->validated_by)->toBeNull()
        ->and(Assessment::where('cbt_test_id', $second->id)->exists())->toBeFalse()
        ->and($second->events()->pluck('event')->all())->toBe(['created', 'submitted'])
        ->and($first->fresh()->status)->toBe('live');
});

it('lets the next CBT through once the live one is closed', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = pendingCbt($school, 'CSC201', 'Mid CSC');
    $second = pendingCbt($school, 'MTH201', 'Mid MTH');

    $first->approve($officer);
    $first->fresh()->close($officer);

    $second->approve($officer);

    expect($second->fresh()->status)->toBe('live')->and($first->fresh()->status)->toBe('closed');

    // and now the first one is the one that has to wait
    expect(fn () => pendingCbt($school, 'PHY201', 'Mid PHY')->approve($officer))->toThrow(DomainException::class, '"Mid MTH" (MTH201)');
});

it('applies per school: another school\'s live CBT does not block this one', function () {
    $school = School::factory()->create();
    $other = School::factory()->create();
    $officer = examOfficerFor($school);

    pendingCbt($other, 'CSC201', 'Other school CBT')->approve(examOfficerFor($other));
    $mine = pendingCbt($school, 'CSC201', 'My CBT');
    $mine->approve($officer);

    expect($mine->fresh()->status)->toBe('live');
});

it('also stops a closed CBT being reopened while another one is live', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    $first = pendingCbt($school, 'CSC201', 'Mid CSC');
    $second = pendingCbt($school, 'MTH201', 'Mid MTH');

    $first->approve($officer);
    $first->fresh()->close($officer);
    $second->approve($officer);

    expect(fn () => $first->fresh()->reopen($officer, 'Missed by one student'))->toThrow(DomainException::class, 'Another CBT is still live: "Mid MTH" (MTH201)')
        ->and($first->fresh()->status)->toBe('closed')->and($first->fresh()->reopen_count)->toBe(0);

    $second->fresh()->close($officer);
    $first->fresh()->reopen($officer, 'Missed by one student');

    expect($first->fresh()->status)->toBe('live');
});

it('does not stop lecturers submitting CBTs, so several can wait in the queue', function () {
    $school = School::factory()->create();
    $officer = examOfficerFor($school);
    pendingCbt($school, 'CSC201', 'Live one')->approve($officer);

    $queued = pendingCbt($school, 'MTH201', 'Queued');
    $another = pendingCbt($school, 'PHY201', 'Also queued');

    expect($queued->status)->toBe('pending_review')->and($another->status)->toBe('pending_review')
        ->and($queued->otherLiveCbts()->pluck('title')->all())->toBe(['Live one']);
});
