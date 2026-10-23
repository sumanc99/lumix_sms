<?php

use App\Actions\Cbt\CbtAttemptException;
use App\Actions\Cbt\CloseCbtSession;
use App\Actions\Cbt\StartCbtAttempt;
use App\Actions\Cbt\VerifyCbtAccessCode;
use App\Actions\IssueCbtAccessCodes;
use App\Models\AcademicSession;
use App\Models\CbtAccessCode;
use App\Models\CbtAttempt;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;

/**
 * A live CBT with a single MCQ and one registered student - enough to issue,
 * verify, and spend an access code.
 */
function accessCodeScenario(): array
{
    $school = School::factory()->create();
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'code' => 'CSC201', 'level_code' => null]);
    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);

    $cbt = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Access Code CBT',
        'type' => 'test', 'duration_minutes' => 30, 'max_score' => 10, 'status' => 'draft', 'starts_at' => null, 'ends_at' => null,
    ]);

    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => 'mcq', 'marks' => 2, 'order' => 0]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => true, 'order' => 0]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'is_correct' => false, 'order' => 1]);

    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id]);
    CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);

    $cbt->publish($officer);

    return ['school' => $school, 'session' => $session, 'course' => $course, 'cbt' => $cbt->fresh(), 'student' => $student, 'officer' => $officer];
}

// --------------------------------------------------------------- the model

it('stores only a hash, never the plaintext', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);

    expect($issued['code']->toArray())->not->toHaveKey('code_hash')
        ->and($issued['code']->isCorrect($issued['plaintext']))->toBeTrue()
        ->and($issued['code']->isCorrect('wrong-code'))->toBeFalse();
});

it('refuses to regenerate or revoke a code that has already been activated', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $s['cbt']->id, 'student_id' => $s['student']->id]);
    $issued['code']->activate($attempt, '127.0.0.1', 'test-agent', $issued['plaintext']);

    expect(fn () => $issued['code']->fresh()->regenerate())->toThrow(DomainException::class)
        ->and(fn () => $issued['code']->fresh()->revoke($s['officer'], 'test'))->toThrow(DomainException::class);
});

it('refuses to activate a code that was rotated after it was checked but before activation ran', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $s['cbt']->id, 'student_id' => $s['student']->id]);

    // simulates a concurrent retake resetting the code in the gap between
    // VerifyCbtAccessCode's judgment and this activation
    CbtAccessCode::find($issued['code']->id)->resetForRetake();

    expect($issued['code']->activate($attempt, null, null, $issued['plaintext']))->toBeFalse()
        ->and(CbtAccessCode::find($issued['code']->id)->status)->toBe(CbtAccessCode::ISSUED);
});

it('locks a code after too many wrong entries', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $code = $issued['code'];

    for ($i = 0; $i < CbtAccessCode::MAX_FAILURES; $i++) {
        $code->recordFailure();
    }

    expect($code->status)->toBe(CbtAccessCode::REVOKED);
});

// -------------------------------------------------------------- the start flow

it('refuses to start without a code, with the wrong code, or with another student\'s code', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);

    $stranger = Student::factory()->create(['school_id' => $s['school']->id]);

    expect(fn () => app(VerifyCbtAccessCode::class)->handle($s['student'], $s['cbt'], ''))
        ->toThrow(CbtAttemptException::class)
        ->and(fn () => app(VerifyCbtAccessCode::class)->handle($s['student'], $s['cbt'], 'totally-wrong'))
        ->toThrow(CbtAttemptException::class)
        ->and(fn () => app(VerifyCbtAccessCode::class)->handle($stranger, $s['cbt'], $issued['plaintext']))
        ->toThrow(CbtAttemptException::class);

    expect($issued['code']->fresh()->fail_count)->toBe(1); // only the wrong-code attempt counts as a failure
});

it('accepts a code regardless of case, since codes are generated from an uppercase-only alphabet', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);

    $accessCode = app(VerifyCbtAccessCode::class)->handle($s['student'], $s['cbt'], ' '.mb_strtolower($issued['plaintext']).' ');

    expect($accessCode->id)->toBe($issued['code']->id);
});

it('starts the attempt with a correct code, and activating it is recorded on the CBT\'s own history', function () {
    $s = accessCodeScenario();
    $plaintext = issueAccessCodePlaintext($s);

    $this->actingAs($s['student'], 'student')
        ->post(route('student.cbt.start', $s['cbt']), ['code' => $plaintext])
        ->assertRedirect(route('student.cbt.attempts.take', CbtAttempt::firstOrFail()));

    $attempt = CbtAttempt::firstOrFail();
    $code = CbtAccessCode::where('cbt_test_id', $s['cbt']->id)->where('student_id', $s['student']->id)->first();

    expect($code->status)->toBe(CbtAccessCode::ACTIVATED)
        ->and($code->attempt_id)->toBe($attempt->id)
        ->and($s['cbt']->events()->where('event', 'access_code_activated')->exists())->toBeTrue();
});

it('refuses a revoked, expired, or already-used code', function () {
    $s = accessCodeScenario();

    $revoked = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null)['code'];
    $revoked->update(['status' => CbtAccessCode::REVOKED]);
    expectAccessCodeRefusal($s['student'], $s['cbt'], 'anything', 'code_revoked');

    $revoked->delete();
    $expired = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], now()->subMinute());
    expectAccessCodeRefusal($s['student'], $s['cbt'], $expired['plaintext'], 'code_expired');

    // "already used" with no attempt of this student's own to fall back to
    // (defensive: this cannot happen through the normal flow, since a code's
    // own lookup is already scoped to this student, but the check guards
    // against it regardless - e.g. a corrupted or manually-edited row)
    $expired['code']->delete();
    $used = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $used['code']->update(['status' => CbtAccessCode::USED, 'attempt_id' => null]);
    expectAccessCodeRefusal($s['student'], $s['cbt'], $used['plaintext'], 'code_already_used');
});

function issueAccessCodePlaintext(array $s): string
{
    return CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null)['plaintext'];
}

function expectAccessCodeRefusal(Student $student, CbtTest $cbt, string $code, string $expected): void
{
    try {
        app(VerifyCbtAccessCode::class)->handle($student, $cbt, $code);
    } catch (CbtAttemptException $exception) {
        expect($exception->errorCode)->toBe($expected);

        return;
    }

    throw new RuntimeException("Expected the refusal \"{$expected}\".");
}

// -------------------------------------------------------- bulk issuance & lifecycle

it('bulk-issues a code per eligible registered student, skipping one already activated', function () {
    $s = accessCodeScenario();
    $second = Student::factory()->create(['school_id' => $s['school']->id, 'department_id' => $s['course']->department_id]);
    CourseRegistration::factory()->approved()->create(['student_id' => $second->id, 'course_id' => $s['course']->id, 'academic_session_id' => $s['session']->id]);

    $existingIssued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $s['cbt']->id, 'student_id' => $s['student']->id]);
    $existingIssued['code']->activate($attempt, null, null, $existingIssued['plaintext']);

    $sheet = app(IssueCbtAccessCodes::class)->handle($s['cbt'], $s['officer']);

    expect($sheet['rows'])->toHaveCount(1)
        ->and($sheet['rows'][0]['matric'])->toBe($second->matric_number)
        ->and(CbtAccessCode::where('student_id', $s['student']->id)->first()->status)->toBe(CbtAccessCode::ACTIVATED);
});

it('tops up a revoked code during bulk issuance, not just a missing one', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $issued['code']->update(['status' => CbtAccessCode::REVOKED]);

    $sheet = app(IssueCbtAccessCodes::class)->handle($s['cbt'], $s['officer']);

    expect($sheet['rows'])->toHaveCount(1)
        ->and($sheet['rows'][0]['matric'])->toBe($s['student']->matric_number)
        ->and(CbtAccessCode::find($issued['code']->id)->status)->toBe(CbtAccessCode::ISSUED);
});

it('deletes every access code once the cbt closes', function () {
    $s = accessCodeScenario();
    CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);

    app(CloseCbtSession::class)->handle($s['cbt'], $s['officer']);

    expect(CbtAccessCode::where('cbt_test_id', $s['cbt']->id)->count())->toBe(0);
});

it('marks the code used once the attempt it unlocked is finalized', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);
    $issued['code']->activate($attempt, null, null, $issued['plaintext']);

    $attempt->finalize();

    expect($issued['code']->fresh()->status)->toBe(CbtAccessCode::USED);
});

// ---------------------------------------------------------------- retakes need a new code

it('resets the student\'s code to a brand new one when a retake is granted', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);
    $issued['code']->activate($attempt, null, null, $issued['plaintext']);
    $attempt->finalize();

    $newCode = $attempt->allowRetake($s['officer'], 'Power outage.');

    $code = CbtAccessCode::where('cbt_test_id', $s['cbt']->id)->where('student_id', $s['student']->id)->first();

    expect($newCode)->not->toBe($issued['plaintext'])
        ->and($code->status)->toBe(CbtAccessCode::ISSUED)
        ->and($code->isCorrect($newCode))->toBeTrue()
        ->and($code->isCorrect($issued['plaintext']))->toBeFalse();
});

it('issues a fresh code on retake even if the attempt never had one', function () {
    $s = accessCodeScenario();
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']); // no access code in play at all
    $attempt->finalize();

    $newCode = $attempt->allowRetake($s['officer'], 'Technical issue.');

    $code = CbtAccessCode::where('cbt_test_id', $s['cbt']->id)->where('student_id', $s['student']->id)->first();

    expect($code)->not->toBeNull()
        ->and($code->isCorrect($newCode))->toBeTrue();
});

it('refuses the old code and accepts the new one after a retake, resuming the same attempt', function () {
    $s = accessCodeScenario();
    $issued = CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null);

    $this->actingAs($s['student'], 'student')
        ->post(route('student.cbt.start', $s['cbt']), ['code' => $issued['plaintext']]);
    $attempt = CbtAttempt::firstOrFail();
    $attempt->finalize();

    $newCode = $attempt->allowRetake($s['officer'], 'Power outage.');

    expectAccessCodeRefusal($s['student'], $s['cbt'], $issued['plaintext'], 'code_incorrect');

    $this->actingAs($s['student'], 'student')
        ->post(route('student.cbt.start', $s['cbt']), ['code' => $newCode])
        ->assertRedirect(route('student.cbt.attempts.take', $attempt->id));

    expect(CbtAttempt::count())->toBe(1)
        ->and(CbtAccessCode::where('cbt_test_id', $s['cbt']->id)->where('student_id', $s['student']->id)->first()->status)
        ->toBe(CbtAccessCode::ACTIVATED);
});
