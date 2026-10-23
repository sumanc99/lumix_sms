<?php

use App\Actions\Cbt\BuildCbtPaper;
use App\Actions\Cbt\CbtAttemptException;
use App\Actions\Cbt\FinalizeExpiredCbtAttempts;
use App\Actions\Cbt\ManageAttemptSession;
use App\Actions\Cbt\RecordCbtAttemptEvents;
use App\Actions\Cbt\SaveCbtAnswers;
use App\Actions\Cbt\StartCbtAttempt;
use App\Actions\Cbt\SubmitCbtAttempt;
use App\Models\AcademicSession;
use App\Models\AssessmentResult;
use App\Models\CbtAccessCode;
use App\Models\CbtAnswer;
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
use Illuminate\Support\Str;

/**
 * A live CBT (30 minutes) with two 2-mark MCQs and one 1-mark true/false, and a registered student.
 * In each question the FIRST option is the correct one.
 */
function takingScenario(array $cbtOverrides = []): array
{
    $school = School::factory()->create();
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'code' => 'CSC201', 'level_code' => null]);
    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);

    $cbt = CbtTest::factory()->create($cbtOverrides + [
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Mid CBT', 'type' => 'test',
        'duration_minutes' => 30, 'max_score' => 20, 'status' => 'draft', 'starts_at' => null, 'ends_at' => null,
    ]);

    $questions = collect([['mcq', 2, ['4', '5', '6']], ['mcq', 2, ['Paris', 'Rome']], ['true_false', 1, ['True', 'False']]])->map(function (array $spec, int $i) use ($cbt) {
        [$kind, $marks, $options] = $spec;
        $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => $kind, 'marks' => $marks, 'order' => $i, 'question_text' => "Question {$i}?"]);
        foreach ($options as $n => $text) {
            CbtOption::factory()->create(['cbt_question_id' => $question->id, 'option_text' => $text, 'is_correct' => $n === 0, 'order' => $n]);
        }

        return $question->load('options');
    });

    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id]);
    $registration = CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);

    $cbt->publish($officer);

    return ['school' => $school, 'session' => $session, 'course' => $course, 'cbt' => $cbt->fresh(), 'questions' => $questions, 'student' => $student, 'registration' => $registration, 'officer' => $officer];
}

/** Starts the attempt and opens its session, returning [attempt, token]. */
function beginAttempt(array $s): array
{
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);
    $token = app(ManageAttemptSession::class)->open($attempt);

    return [$attempt->fresh(), $token];
}

/** Issues an access code for the scenario's student and returns the plaintext. */
function issueAccessCode(array $s): string
{
    return CbtAccessCode::issueFor($s['cbt'], $s['student'], $s['officer'], null)['plaintext'];
}

/** One answer entry: choose the correct (first) or a wrong (second) option of a question. */
function pick(CbtQuestion $question, bool $correct, int $revision = 1, bool $flagged = false): array
{
    return ['question_id' => $question->id, 'option_id' => $question->options[$correct ? 0 : 1]->id, 'revision' => $revision, 'flagged' => $flagged];
}

function expectRefusal(callable $action, string $code): void
{
    try {
        $action();
    } catch (CbtAttemptException $exception) {
        expect($exception->errorCode)->toBe($code);

        return;
    }

    throw new RuntimeException("Expected the refusal \"{$code}\".");
}

// ---------------------------------------------------------------- starting

it('starts one attempt with a server-set deadline, and starting again resumes the same attempt', function () {
    $s = takingScenario();
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt'], '10.0.0.5', 'Mozilla/5.0');

    expect($attempt->status)->toBe('in_progress')
        ->and($attempt->started_at->diffInMinutes($attempt->expires_at))->toBe(30.0)
        ->and($attempt->started_ip)->toBe('10.0.0.5')->and($attempt->seed)->toBeInt()
        ->and($attempt->events()->pluck('type')->all())->toBe(['started']);

    $again = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);

    expect($again->id)->toBe($attempt->id)->and(CbtAttempt::count())->toBe(1);
});

it('never lets the deadline run past the CBT\'s own closing time', function () {
    $s = takingScenario(['ends_at' => now()->addMinutes(10)]);
    $attempt = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);

    expect((int) round(now()->diffInMinutes($attempt->expires_at)))->toBe(10);
});

it('only lets an eligible student start: registered, in the school, and the CBT live and open', function () {
    $s = takingScenario();
    $start = fn (Student $student, ?CbtTest $cbt = null) => fn () => app(StartCbtAttempt::class)->handle($student, $cbt ?? $s['cbt']);

    $stranger = Student::factory()->create(['school_id' => $s['school']->id]);                       // not registered
    $otherSchool = Student::factory()->create();                                                       // another school
    $pending = Student::factory()->create(['school_id' => $s['school']->id]);
    CourseRegistration::factory()->create(['student_id' => $pending->id, 'course_id' => $s['course']->id, 'academic_session_id' => $s['session']->id, 'status' => 'pending']);

    foreach ([$stranger, $otherSchool, $pending] as $student) {
        expectRefusal($start($student), 'not_eligible');
    }

    $s['cbt']->update(['starts_at' => now()->addHour()]);
    expectRefusal($start($s['student']), 'not_open_yet');

    $s['cbt']->update(['starts_at' => null, 'ends_at' => now()->subMinute()]);
    expectRefusal($start($s['student']), 'closed');

    $s['cbt']->update(['ends_at' => null, 'status' => 'closed']);
    expectRefusal($start($s['student']), 'not_eligible');

    expect(CbtAttempt::count())->toBe(0);
});

it('does not allow a second attempt once one has been submitted', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SubmitCbtAttempt::class)->handle($attempt, $token, []);

    expectRefusal(fn () => app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']), 'already_submitted');
    expect(CbtAttempt::count())->toBe(1);
});

// ---------------------------------------------------------------- one session at a time

it('keeps an attempt to one window, with logged and limited takeovers', function () {
    $s = takingScenario();
    $session = app(ManageAttemptSession::class);
    [$attempt, $first] = beginAttempt($s);

    // a second window is refused while the first is live
    expectRefusal(fn () => $session->open($attempt->fresh()), 'session_taken');
    expect(fn () => $session->open($attempt->fresh()))->toThrow(fn (CbtAttemptException $e) => expect($e->context['can_take_over'])->toBeTrue());

    // once the first has gone quiet it can be replaced silently
    $this->travel(60)->seconds();
    $second = $session->open($attempt->fresh());
    expect($second)->not->toBe($first)->and($attempt->fresh()->events()->pluck('type')->all())->toBe(['started', 'resumed']);

    // the old window's token no longer works
    expectRefusal(fn () => app(SaveCbtAnswers::class)->handle($attempt->fresh(), $first, []), 'session_taken');

    // deliberate takeovers are logged and capped at three
    foreach (range(1, 3) as $n) {
        $session->claim($attempt->fresh());
    }
    expect($attempt->fresh()->claim_count)->toBe(3)->and($attempt->fresh()->events()->where('type', 'session_claimed')->count())->toBe(3);
    expectRefusal(fn () => $session->claim($attempt->fresh()), 'takeover_limit');

    // an Exam Officer can reset it
    $session->reset($attempt->fresh());
    expect($attempt->fresh()->claim_count)->toBe(0)->and($attempt->fresh()->session_token)->toBeNull();
});

it('lets the next window in straight away when the last one released the attempt', function () {
    $s = takingScenario();
    $session = app(ManageAttemptSession::class);
    [$attempt, $token] = beginAttempt($s);

    $session->release($attempt->fresh(), 'not-the-token');
    expectRefusal(fn () => $session->open($attempt->fresh()), 'session_taken');   // a wrong token releases nothing

    $session->release($attempt->fresh(), $token);

    expect($session->open($attempt->fresh()))->toBeString();
});

// ---------------------------------------------------------------- the paper

it('sends the paper without any correct-answer information, in a stable order', function () {
    $s = takingScenario(['shuffle_questions' => true, 'shuffle_options' => true]);
    [$attempt] = beginAttempt($s);

    $paper = app(BuildCbtPaper::class)->handle($attempt->load('cbtTest'));
    $json = json_encode($paper);

    expect($paper['questions'])->toHaveCount(3)
        ->and($json)->not->toContain('is_correct')->not->toContain('correct')
        ->and(array_keys($paper['questions'][0]))->toBe(['id', 'number', 'text', 'type', 'marks', 'options'])
        ->and(array_keys($paper['questions'][0]['options'][0]))->toBe(['id', 'text'])
        ->and(app(BuildCbtPaper::class)->handle($attempt->fresh()->load('cbtTest')))->toBe($paper)   // a refresh shows the same order
        ->and(collect($paper['questions'])->pluck('number')->all())->toBe([1, 2, 3]);
});

// ---------------------------------------------------------------- saving answers

it('saves answers idempotently: repeats, stale revisions and out-of-order requests change nothing', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $save = fn (array $answers) => app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, $answers);
    [$q1, $q2] = [$s['questions'][0], $s['questions'][1]];

    $first = $save([pick($q1, true, 1), pick($q2, false, 1)]);
    expect($first['acknowledged'])->toBe([$q1->id => 1, $q2->id => 1])->and($first['saved'])->toBe(2);

    // retrying the same request saves nothing and creates no rows
    expect($save([pick($q1, true, 1), pick($q2, false, 1)])['saved'])->toBe(0)->and(CbtAnswer::count())->toBe(2);

    // the answer is changed (revision 2), then an older queued write (revision 1) arrives late
    $save([pick($q1, false, 2)]);
    $late = $save([pick($q1, true, 1)]);

    expect($late['saved'])->toBe(0)->and($late['acknowledged'][$q1->id])->toBe(2)
        ->and(CbtAnswer::where('cbt_question_id', $q1->id)->value('cbt_option_id'))->toBe($q1->options[1]->id);

    // clearing an answer and flagging for review are answers too
    $save([['question_id' => $q1->id, 'option_id' => null, 'revision' => 3, 'flagged' => true]]);
    $row = CbtAnswer::where('cbt_question_id', $q1->id)->first();

    expect($row->cbt_option_id)->toBeNull()->and($row->flagged)->toBeTrue()->and($row->revision)->toBe(3)->and(CbtAnswer::count())->toBe(2);
});

it('refuses answers for questions or options that are not part of this attempt', function () {
    $s = takingScenario();
    $other = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $save = fn (array $answers) => fn () => app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, $answers);

    expectRefusal($save([['question_id' => $other['questions'][0]->id, 'option_id' => null, 'revision' => 1]]), 'invalid_question');
    expectRefusal($save([['question_id' => $s['questions'][0]->id, 'option_id' => $s['questions'][1]->options[0]->id, 'revision' => 1]]), 'invalid_option');
    expectRefusal($save([['question_id' => 999999, 'option_id' => null, 'revision' => 1]]), 'invalid_question');

    expect(CbtAnswer::count())->toBe(0);
});

it('refuses writes without the session token or once the attempt has ended', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);

    expectRefusal(fn () => app(SaveCbtAnswers::class)->handle($attempt->fresh(), null, [pick($s['questions'][0], true)]), 'session_taken');
    expectRefusal(fn () => app(SaveCbtAnswers::class)->handle($attempt->fresh(), 'guess', [pick($s['questions'][0], true)]), 'session_taken');

    app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, []);

    expectRefusal(fn () => app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($s['questions'][0], true)]), 'not_in_progress');
    expect(CbtAnswer::count())->toBe(0);
});

it('follows the server clock: a short grace after the deadline for queued answers, then nothing', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $save = fn (array $answers) => app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, $answers);

    $save([pick($s['questions'][0], true, 1)]);                         // 2 marks, saved in time

    $this->travel(30 * 60 + 60)->seconds();                             // a minute past the deadline: inside the 90 s grace
    $save([pick($s['questions'][1], true, 1)]);                         // a queued answer still gets through
    expect($attempt->fresh()->events()->where('type', 'late_answers_accepted')->count())->toBe(1);

    $this->travel(60)->seconds();                                       // now past the grace
    expectRefusal(fn () => $save([pick($s['questions'][2], true, 1)]), 'attempt_expired');

    $ended = $attempt->fresh();

    expect($ended->status)->toBe('auto_submitted')->and($ended->finalized_reason)->toBe('time_expired')
        ->and((float) $ended->score)->toBe(4.0)                         // what the server held: 2 + 2 marks
        ->and($ended->events()->pluck('type')->all())->toContain('time_expired')
        ->and(CbtAnswer::count())->toBe(2);
});

// ---------------------------------------------------------------- violations

it('counts tab switches on the server and warns before it submits', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $record = fn (array $events) => app(RecordCbtAttemptEvents::class)->handle($attempt->fresh(), $token, $events);
    $event = fn (string $id, string $type = 'tab_hidden', ?string $at = null) => ['id' => $id, 'type' => $type, 'occurred_at' => $at];

    $first = $record([$event('a1')]);
    expect($first['outcome'])->toBe('warning')->and($first['violations'])->toBe(1)->and($first['violation_limit'])->toBe(3);

    // the same report retried is not counted again, and a blur or a connection change is logged but not counted
    expect($record([$event('a1')])['violations'])->toBe(1);
    expect($record([$event('b1', 'window_blur'), $event('c1', 'offline'), $event('d1', 'online')])['violations'])->toBe(1);

    // a rapid repeat within the debounce counts once
    $this->travel(10)->seconds();
    $record([$event('e1', 'tab_hidden', now()->toIso8601String())]);
    expect($record([$event('e2', 'page_hide', now()->addSecond()->toIso8601String())])['violations'])->toBe(2);

    // unknown event types are ignored
    expect($record([['id' => 'x', 'type' => 'give_me_full_marks']])['violations'])->toBe(2);

    // the third counted violation submits the attempt
    $this->travel(10)->seconds();
    $last = $record([$event('f1', 'tab_hidden', now()->toIso8601String())]);

    expect($last['outcome'])->toBe('submitted')->and($last['status'])->toBe('auto_submitted')->and($last['finalized_reason'])->toBe('violation')
        ->and($attempt->fresh()->events()->where('counted', true)->count())->toBe(3)
        ->and($attempt->fresh()->events()->pluck('type')->all())->toContain('warning_issued')->toContain('auto_submitted');

    expectRefusal(fn () => $record([$event('g1')]), 'not_in_progress');
});

it('uses a stricter default limit for an exam, and the CBT\'s own limit when it has one', function () {
    $exam = takingScenario(['type' => 'exam']);
    $immediate = takingScenario(['violation_limit' => 1]);

    expect($exam['cbt']->effectiveViolationLimit())->toBe(2)->and($immediate['cbt']->effectiveViolationLimit())->toBe(1);

    [$attempt, $token] = beginAttempt($immediate);
    $result = app(RecordCbtAttemptEvents::class)->handle($attempt, $token, [['id' => 'z1', 'type' => 'tab_hidden']]);

    expect($result['outcome'])->toBe('submitted');
});

it('lets an Admin or Exam Officer allow a retake after a violation auto-submit, resetting the attempt in place', function () {
    $s = takingScenario(['violation_limit' => 1]);
    [$attempt, $token] = beginAttempt($s);
    app(RecordCbtAttemptEvents::class)->handle($attempt, $token, [['id' => 'z1', 'type' => 'tab_hidden']]);

    $violated = $attempt->fresh();
    expect($violated->status)->toBe('auto_submitted')->and($violated->finalized_reason)->toBe('violation');

    CbtAnswer::create(['cbt_attempt_id' => $violated->id, 'cbt_question_id' => $s['questions'][0]->id, 'cbt_option_id' => $s['questions'][0]->options[0]->id]);

    $violated->allowRetake($s['officer'], 'Power outage during the test.');

    $fresh = $attempt->fresh();
    expect($fresh->status)->toBe('in_progress')->and($fresh->submitted_at)->toBeNull()
        ->and($fresh->score)->toBeNull()->and($fresh->finalized_reason)->toBeNull()
        ->and($fresh->violation_count)->toBe(0)->and($fresh->session_token)->toBeNull()
        ->and($fresh->expires_at->isFuture())->toBeTrue()
        ->and($fresh->answers()->count())->toBe(0);

    $event = $fresh->events()->where('type', 'retake_granted')->first();
    expect($event->meta['reason'])->toBe('Power outage during the test.')
        ->and($event->meta['granted_by'])->toBe($s['officer']->id)
        ->and($event->meta['previous_violations'])->toBe(1);

    // the student resumes the very same attempt - no second row is ever created
    $resumed = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']);
    expect($resumed->id)->toBe($attempt->id)->and($resumed->isInProgress())->toBeTrue();
});

it('allows a retake for any reason the attempt ended, permanently recorded on the CBT itself', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SubmitCbtAttempt::class)->handle($attempt, $token, []);

    $submitted = $attempt->fresh();
    expect($submitted->finalized_reason)->toBe('student');

    $submitted->allowRetake($s['officer'], 'Student\'s laptop crashed mid-test.');

    $fresh = $attempt->fresh();
    expect($fresh->status)->toBe('in_progress')->and($fresh->attempt_number)->toBe(2);

    // the durable record lives on the CBT itself, not just the attempt's own
    // (temporary) event log - it must survive the attempt being deleted later
    $permanent = $s['cbt']->fresh()->events()->where('event', 'retake_granted')->first();
    expect($permanent)->not->toBeNull()
        ->and($permanent->user_id)->toBe($s['officer']->id)
        ->and($permanent->note)->toBe('Student\'s laptop crashed mid-test.')
        ->and($permanent->meta['student_id'])->toBe($s['student']->id)
        ->and($permanent->meta['attempt_number_before'])->toBe(1)
        ->and($permanent->meta['previous_finalized_reason'])->toBe('student');
});

it('refuses a retake unless the attempt has ended, the CBT is live, and a reason is given', function () {
    $s = takingScenario();
    [$attempt] = beginAttempt($s);

    expect(fn () => $attempt->fresh()->allowRetake($s['officer'], 'Reason'))->toThrow(DomainException::class, 'already ended');

    $violating = takingScenario(['violation_limit' => 1]);
    [$vAttempt, $vToken] = beginAttempt($violating);
    app(RecordCbtAttemptEvents::class)->handle($vAttempt, $vToken, [['id' => 'z1', 'type' => 'tab_hidden']]);

    expect(fn () => $vAttempt->fresh()->allowRetake($violating['officer'], '   '))->toThrow(DomainException::class, 'reason');

    $violating['cbt']->fresh()->close($violating['officer']);
    expect(fn () => $vAttempt->fresh()->allowRetake($violating['officer'], 'Reason'))->toThrow(DomainException::class, 'live');
});

it('refuses a retake once the student\'s course registration is no longer approved', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SubmitCbtAttempt::class)->handle($attempt, $token, []);

    $s['registration']->update(['status' => 'rejected']);

    expect(fn () => $attempt->fresh()->allowRetake($s['officer'], 'Reason'))
        ->toThrow(DomainException::class, 'no longer has an approved registration');
});

it('skips a finalized attempt with no approved registration when the CBT closes, without failing the others', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SubmitCbtAttempt::class)->handle($attempt, $token, []);

    $s['registration']->update(['status' => 'rejected']);

    $s['cbt']->fresh()->close($s['officer']);

    expect($s['cbt']->fresh()->status)->toBe('closed')
        ->and(AssessmentResult::count())->toBe(0);
});

it('updates the official result after a reopen, retake, and second close', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    [$q1, $q2, $q3] = $s['questions']->all();

    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($q1, true, 1)]);
    app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [$q1->id => 1]); // 2 of 5 marks -> 8 of 20
    $s['cbt']->fresh()->close($s['officer']);

    $first = AssessmentResult::sole();
    expect((float) $first->score)->toBe(8.0);

    $s['cbt']->fresh()->reopen($s['officer'], 'Student disputed the result.');
    $attempt->fresh()->allowRetake($s['officer'], 'Grading dispute upheld.');

    $retaken = app(StartCbtAttempt::class)->handle($s['student'], $s['cbt']->fresh());
    $newToken = app(ManageAttemptSession::class)->open($retaken);
    app(SaveCbtAnswers::class)->handle($retaken->fresh(), $newToken, [pick($q1, true, 1), pick($q2, true, 1), pick($q3, true, 1)]);
    app(SubmitCbtAttempt::class)->handle($retaken->fresh(), $newToken, [$q1->id => 1, $q2->id => 1, $q3->id => 1]); // 5 of 5 -> 20 of 20

    $s['cbt']->fresh()->close($s['officer']);

    $second = AssessmentResult::sole();
    expect($second->id)->toBe($first->id)
        ->and((float) $second->score)->toBe(20.0)
        ->and($second->changes()->count())->toBe(2);
});

it('keeps a forged event time inside the attempt', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);

    app(RecordCbtAttemptEvents::class)->handle($attempt, $token, [
        ['id' => 'past', 'type' => 'offline', 'occurred_at' => '2001-01-01T00:00:00Z'],
        ['id' => 'future', 'type' => 'online', 'occurred_at' => '2999-01-01T00:00:00Z'],
    ]);

    $events = $attempt->fresh()->events()->whereIn('type', ['offline', 'online'])->get();

    expect($events[0]->occurred_at->equalTo($attempt->fresh()->started_at))->toBeTrue()
        ->and($events[1]->occurred_at->lessThanOrEqualTo(now()))->toBeTrue();
});

// ---------------------------------------------------------------- submitting

it('submits after confirming everything is saved, grades on the server, and keeps the score provisional until the CBT closes', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    [$q1, $q2, $q3] = $s['questions']->all();

    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($q1, true, 1), pick($q2, false, 1), pick($q3, true, 2)]);

    $outcome = app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [$q1->id => 1, $q2->id => 1, $q3->id => 2]);
    $done = $attempt->fresh();

    expect($outcome)->toMatchArray(['status' => 'submitted', 'answered' => 3, 'total' => 3])
        ->and($done->finalized_reason)->toBe('student')->and($done->session_token)->toBeNull()
        ->and((float) $done->score)->toBe(3.0)                                    // q1 (2) + q3 (1); q2 wrong
        ->and($attempt->fresh()->events()->pluck('type')->all())->toContain('submitted')
        ->and(AssessmentResult::count())->toBe(0);                                // provisional - the CBT hasn't closed

    // submitting again is harmless and reports the same outcome
    expect(app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [])['status'])->toBe('submitted')
        ->and(AssessmentResult::count())->toBe(0);

    $s['cbt']->fresh()->close($s['officer']);

    $result = AssessmentResult::sole();

    expect($result->student_id)->toBe($s['student']->id)->and($result->cbt_attempt_id)->toBe($attempt->id)
        ->and((float) $result->score)->toBe(12.0);                                // 3 of 5 marks, counting out of 20
});

it('refuses to submit while answers the browser holds have not reached the server', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    [$q1, $q2] = [$s['questions'][0], $s['questions'][1]];

    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($q1, true, 1)]);

    // the browser believes q2 (revision 1) and q1 (revision 2) are saved, but the server has not got them
    try {
        app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [$q1->id => 2, $q2->id => 1]);
        throw new RuntimeException('should have been refused');
    } catch (CbtAttemptException $e) {
        expect($e->errorCode)->toBe('sync_mismatch')->and($e->context['missing'])->toEqualCanonicalizing([$q1->id, $q2->id]);
    }

    expect($attempt->fresh()->status)->toBe('in_progress');

    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($q1, false, 2), pick($q2, true, 1)]);

    expect(app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [$q1->id => 2, $q2->id => 1])['status'])->toBe('submitted');
});

it('takes the submit of a student who ran out of time offline as it is: what the server holds counts', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($s['questions'][0], true, 1)]);

    $this->travel(30 * 60 + 30)->seconds();   // inside the grace: the browser reconnects and submits, with answers still unsynced

    $outcome = app(SubmitCbtAttempt::class)->handle($attempt->fresh(), $token, [$s['questions'][0]->id => 1, $s['questions'][1]->id => 1]);

    expect($outcome['status'])->toBe('auto_submitted')->and($outcome['finalized_reason'])->toBe('time_expired')
        ->and((float) $attempt->fresh()->score)->toBe(2.0);
});

// ---------------------------------------------------------------- expiry sweep and closing

it('ends abandoned attempts once their time and grace have passed, and grades what the server held', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($s['questions'][0], true, 1), pick($s['questions'][2], true, 1)]);

    $sweep = app(FinalizeExpiredCbtAttempts::class);

    expect($sweep->sweep())->toBe(0);                          // still inside its time

    $this->travel(30 * 60 + 60)->seconds();
    expect($sweep->sweep())->toBe(0);                          // past the deadline but inside the grace for late syncs

    $this->travel(60)->seconds();
    expect($sweep->sweep())->toBe(1)->and($sweep->sweep())->toBe(0);   // finalized once, never twice

    $ended = $attempt->fresh();

    expect($ended->status)->toBe('auto_submitted')->and($ended->finalized_reason)->toBe('time_expired')
        ->and((float) $ended->score)->toBe(3.0)
        ->and(AssessmentResult::count())->toBe(0);              // still provisional - the CBT hasn't closed

    $s['cbt']->fresh()->close($s['officer']);

    expect((float) AssessmentResult::sole()->score)->toBe(12.0);
});

it('ends attempts in progress when the Exam Officer closes the CBT, and records why', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SaveCbtAnswers::class)->handle($attempt->fresh(), $token, [pick($s['questions'][0], true, 1)]);

    $s['cbt']->fresh()->close($s['officer']);

    expect($attempt->fresh()->status)->toBe('auto_submitted')->and($attempt->fresh()->finalized_reason)->toBe('cbt_closed')
        ->and((float) $attempt->fresh()->score)->toBe(2.0);
});

it('has a scheduled command that runs the sweep', function () {
    $s = takingScenario();
    beginAttempt($s);
    $this->travel(30 * 60 + 200)->seconds();

    $this->artisan('cbt:finalize-expired')->expectsOutput('Finalized 1 expired CBT attempt(s).')->assertSuccessful();
});

// ---------------------------------------------------------------- HTTP: the student's screens

it('sends guests to the shared login and refuses their JSON calls', function () {
    $s = takingScenario();
    [$attempt] = beginAttempt($s);

    $this->get(route('student.cbt.index'))->assertRedirect(route('login'));
    $this->get(route('student.cbt.attempts.take', $attempt))->assertRedirect(route('login'));
    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => []])->assertUnauthorized();
});

it('lists only the CBTs the student is registered for, and 404s the rest', function () {
    $s = takingScenario();
    $other = takingScenario(); // another school's live CBT

    $this->actingAs($s['student'], 'student')->get(route('student.cbt.index'))
        ->assertInertia(fn ($page) => $page->component('student/cbt/index')
            ->has('cbts', 1)->where('cbts.0.id', $s['cbt']->id)->where('cbts.0.status', 'available')->where('cbts.0.can_start', true));

    $this->get(route('student.cbt.show', $s['cbt']))->assertOk();
    $this->get(route('student.cbt.show', $other['cbt']))->assertNotFound();
    $this->post(route('student.cbt.start', $other['cbt']))->assertNotFound();
});

it('hides a closed CBT from the list once it has ended, unless the student has an attempt still in progress', function () {
    $s = takingScenario();
    $untouched = takingScenario(['ends_at' => now()->subMinute()]);
    beginAttempt($s); // in progress; its own deadline is unaffected by the CBT closing below
    $s['cbt']->update(['ends_at' => now()->subMinute()]);

    $this->actingAs($s['student'], 'student')->get(route('student.cbt.index'))
        ->assertInertia(fn ($page) => $page->component('student/cbt/index')
            ->has('cbts', 1)->where('cbts.0.id', $s['cbt']->id)->where('cbts.0.status', 'in_progress'));

    $this->actingAs($untouched['student'], 'student')->get(route('student.cbt.index'))
        ->assertInertia(fn ($page) => $page->component('student/cbt/index')->has('cbts', 0));
});

it('hides a submitted CBT from the list, open or closed', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    app(SubmitCbtAttempt::class)->handle($attempt, $token, []);

    $this->actingAs($s['student'], 'student')->get(route('student.cbt.index'))
        ->assertInertia(fn ($page) => $page->component('student/cbt/index')->has('cbts', 0));

    // but it is still reachable directly, by whoever submitted it
    $this->get(route('student.cbt.show', $s['cbt']))->assertOk();
    $this->get(route('student.cbt.attempts.complete', $attempt))->assertOk();
});

it('starts an attempt and serves the paper without any answer key, and never caches it', function () {
    $s = takingScenario();
    $code = issueAccessCode($s);

    $this->actingAs($s['student'], 'student')->post(route('student.cbt.start', $s['cbt']), ['code' => $code])
        ->assertRedirect(route('student.cbt.attempts.take', CbtAttempt::firstOrFail()));

    $response = $this->get(route('student.cbt.attempts.take', CbtAttempt::firstOrFail()))
        ->assertOk()
        ->assertHeader('Cache-Control')
        ->assertInertia(fn ($page) => $page->component('student/cbt/take')
            ->has('paper.questions', 3)->has('token')->where('attempt.status', 'in_progress')->missing('conflict'));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(json_encode($response->inertiaProps()))->not->toContain('is_correct')->not->toContain('correct');
});

it('shows a second window a "continue here" screen instead of the questions, and lets it take over on purpose', function () {
    $s = takingScenario();
    $code = issueAccessCode($s);
    $this->actingAs($s['student'], 'student')->post(route('student.cbt.start', $s['cbt']), ['code' => $code]);
    $attempt = CbtAttempt::firstOrFail();
    $first = $this->get(route('student.cbt.attempts.take', $attempt))->inertiaProps('token');

    $this->get(route('student.cbt.attempts.take', $attempt))
        ->assertInertia(fn ($page) => $page->has('conflict')->missing('paper')->missing('token'));

    $this->post(route('student.cbt.attempts.claim', $attempt))->assertRedirect(route('student.cbt.attempts.take', $attempt));

    $second = $this->get(route('student.cbt.attempts.take', $attempt))
        ->assertInertia(fn ($page) => $page->has('paper.questions', 3)->has('token'))->inertiaProps('token');

    expect($second)->not->toBe($first);

    // the first window can no longer write
    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => [pick($s['questions'][0], true)]], ['X-Attempt-Token' => $first])
        ->assertStatus(409)->assertJsonPath('code', 'session_taken');
});

it('keeps every student to their own attempts', function () {
    $s = takingScenario();
    [$attempt] = beginAttempt($s);
    $stranger = Student::factory()->create(['school_id' => $s['school']->id, 'department_id' => $s['student']->department_id]);

    $this->actingAs($stranger, 'student');

    $this->get(route('student.cbt.attempts.take', $attempt))->assertNotFound();
    $this->get(route('student.cbt.attempts.complete', $attempt))->assertNotFound();
    $this->postJson(route('student.cbt.attempts.submit', $attempt), ['manifest' => []])->assertNotFound();
});

it('saves answers and submits over HTTP, needing the session token, then shows a completion page with no score', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $headers = ['X-Attempt-Token' => $token];
    $this->actingAs($s['student'], 'student');

    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => [pick($s['questions'][0], true)]])
        ->assertStatus(409)->assertJsonPath('code', 'session_taken');

    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => [pick($s['questions'][0], true), pick($s['questions'][1], false)]], $headers)
        ->assertOk()->assertJsonPath('acknowledged.'.$s['questions'][0]->id, 1);

    $this->postJson(route('student.cbt.attempts.heartbeat', $attempt), [], $headers)->assertOk()->assertJsonPath('status', 'in_progress');
    $this->postJson(route('student.cbt.attempts.events', $attempt), ['events' => [['id' => (string) Str::uuid(), 'type' => 'tab_hidden', 'occurred_at' => now()->toIso8601String()]]], $headers)
        ->assertOk()->assertJsonPath('outcome', 'warning');

    $this->get(route('student.cbt.attempts.complete', $attempt))->assertRedirect(route('student.cbt.attempts.take', $attempt));

    $manifest = [$s['questions'][0]->id => 1, $s['questions'][1]->id => 1];
    $this->postJson(route('student.cbt.attempts.submit', $attempt), ['manifest' => $manifest], $headers)
        ->assertOk()->assertJsonPath('status', 'submitted');

    $response = $this->get(route('student.cbt.attempts.complete', $attempt))
        ->assertInertia(fn ($page) => $page->component('student/cbt/complete')->where('outcome.answered', 2)->where('outcome.total', 3)->where('outcome.status', 'submitted'));

    expect(json_encode($response->inertiaProps()))->not->toContain('score');

    // a submitted attempt no longer serves the paper
    $this->get(route('student.cbt.attempts.take', $attempt))->assertRedirect(route('student.cbt.attempts.complete', $attempt));
    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => [pick($s['questions'][2], true)]], $headers)->assertStatus(409);
});

it('refuses malformed answers and ignores event types it does not know', function () {
    $s = takingScenario();
    [$attempt, $token] = beginAttempt($s);
    $this->actingAs($s['student'], 'student');

    $this->postJson(route('student.cbt.attempts.answers', $attempt), ['answers' => [['question_id' => 'x']]], ['X-Attempt-Token' => $token])->assertUnprocessable();
    $this->postJson(route('student.cbt.attempts.events', $attempt), ['events' => [['id' => 'e1', 'type' => 'made_up', 'occurred_at' => 'now']]], ['X-Attempt-Token' => $token])
        ->assertOk()->assertJsonPath('outcome', 'ok');

    expect($attempt->events()->where('type', 'made_up')->exists())->toBeFalse()->and($attempt->fresh()->violation_count)->toBe(0);
});

// ---------------------------------------------------------------- titles

it('refuses to approve a CBT whose title an assessment of the course already uses, with a message rather than a database error', function () {
    $s = takingScenario(['title' => 'CA1']); // approved: its assessment is now "CA1"
    expect($s['cbt']->readinessProblems())->toBe([]); // its own assessment is not a clash

    $clash = CbtTest::factory()->create([
        'course_id' => $s['course']->id, 'academic_session_id' => $s['session']->id, 'title' => 'CA1', 'type' => 'test',
        'duration_minutes' => 30, 'status' => 'draft', 'created_by' => $s['officer']->id,
    ]);

    expect($clash->readinessProblems())->toHaveCount(1)->and($clash->readinessProblems()[0])->toContain('"CA1" is already used')
        ->and(fn () => $clash->publish($s['officer']))->toThrow(DomainException::class, 'already used');

    $clash->update(['title' => 'CA1 (Retake)']);

    expect(CbtTest::titleIsTaken($s['course']->id, $s['session']->id, 'CA1 (Retake)', $clash->id))->toBeFalse();
});
