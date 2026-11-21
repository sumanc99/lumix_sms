<?php

use App\Actions\BuildCbtScoreSheet;
use App\Actions\Cbt\CloseCbtSession;
use App\Actions\GenerateCbtScoreSheetPdf;
use App\Actions\GenerateCbtScoreSheetXlsx;
use App\Actions\Results\MergeAssessments;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentMerge;
use App\Models\AssessmentResult;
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
use Database\Seeders\LevelSeeder;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A CBT (2 x 2-mark MCQ + 1 true/false = 5 marks, counting out of 20), published by the
 * Exam Officer, taken by two of three registered students, and closed. Ada scored 4/5
 * (16/20) and Bola 2/5 (8/20); Chi did not take it.
 */
function closedCbtScenario(string $type = 'test'): array
{
    $school = School::factory()->create(['name' => 'Crestwood University']);
    LevelSeeder::seedSchool($school);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $course = Course::factory()->create(['school_id' => $school->id, 'level_code' => '200L', 'code' => 'CSC201']);

    $user = fn (UserRole $role, ?School $in = null, ?string $name = null) => User::factory()->create(['school_id' => ($in ?? $school)->id, 'name' => $name ?? fake()->name(), 'role' => $role]);
    $officer = $user(UserRole::ExamOfficer, null, 'Dr. Ada Eze');

    $cbt = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'created_by' => $officer->id,
        'title' => 'Mid-semester CBT', 'type' => $type, 'max_score' => 20, 'status' => 'draft',
    ]);

    $questions = [];
    foreach ([['mcq', 2, ['A', 'B', 'C']], ['mcq', 2, ['X', 'Y']], ['true_false', 1, ['True', 'False']]] as $i => [$kind, $marks, $options]) {
        $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => $kind, 'marks' => $marks, 'order' => $i]);
        foreach ($options as $n => $text) {
            CbtOption::factory()->create(['cbt_question_id' => $question->id, 'option_text' => $text, 'is_correct' => $n === 0, 'order' => $n]);
        }
        $questions[] = $question->load('options');
    }

    $register = fn (string $name, string $matric) => CourseRegistration::factory()->approved()->create([
        'student_id' => Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id, 'level' => '200L', 'name' => $name, 'matric_number' => $matric])->id,
        'course_id' => $course->id, 'academic_session_id' => $session->id,
    ]);

    // a student's attempt: the first $correct questions answered correctly, the rest wrongly
    $attempt = function (Student $student, int $correct) use ($cbt, $questions): CbtAttempt {
        $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $cbt->id, 'student_id' => $student->id, 'status' => 'in_progress']);

        foreach ($questions as $i => $question) {
            CbtAnswer::create(['cbt_attempt_id' => $attempt->id, 'cbt_question_id' => $question->id, 'cbt_option_id' => $question->options[$i < $correct ? 0 : 1]->id]);
        }

        return $attempt;
    };

    $ada = $register('Ada Obi', 'CSC/1/001');
    $bola = $register('Bola Ige', 'CSC/1/002');
    $chi = $register('Chi Nwosu', 'CSC/1/003');

    $cbt->publish($officer);
    $attempt($ada->student, 2)->finalize();     // 4 of 5 -> 16 of 20
    $attempt($bola->student, 1)->finalize();    // 2 of 5 -> 8 of 20
    $cbt->fresh()->close($officer);

    return compact('school', 'session', 'course', 'officer', 'ada', 'bola', 'chi', 'attempt', 'user') + ['cbt' => $cbt->fresh()];
}

it('records the CBT lifecycle: who did what, when, and the status before and after', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closedCbtScenario();

    $events = $cbt->events()->get();

    expect($events->pluck('event')->all())->toBe(['created', 'published', 'closed', 'finalized'])
        ->and($events->pluck('user_id')->all())->toBe([$officer->id, $officer->id, $officer->id, $officer->id])
        ->and($events[1]->from_status)->toBe('draft')->and($events[1]->to_status)->toBe('live')
        ->and($events[2]->from_status)->toBe('live')->and($events[2]->to_status)->toBe('closed')
        ->and($events[3]->meta['results'])->toBe(2)
        ->and($events->every(fn ($e) => $e->created_at !== null))->toBeTrue()
        ->and($events[1]->label())->toBe('CBT published');
});

it('reopens a closed CBT, keeping every attempt and result exactly as they were, and records it', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'session' => $session] = closedCbtScenario();
    $assessment = $cbt->assessment;
    $before = AssessmentResult::orderBy('id')->get(['id', 'student_id', 'score', 'cbt_attempt_id', 'recorded_at'])->toArray();
    $attemptsBefore = CbtAttempt::orderBy('id')->get(['id', 'status', 'score', 'submitted_at'])->toArray();
    $changesBefore = DB::table('assessment_result_changes')->count();
    $previousEnd = $cbt->ends_at;

    expect($assessment->fresh()->isFinalized())->toBeTrue();

    $cbt->reopen($officer, 'A hall lost power during the exam.');

    $fresh = $cbt->fresh();

    expect($fresh->status)->toBe('live')->and($fresh->ends_at)->toBeNull()
        ->and($fresh->reopen_count)->toBe(1)->and($fresh->reopened_by)->toBe($officer->id)->and($fresh->reopened_at)->not->toBeNull()
        ->and($assessment->fresh()->status)->toBe('open')->and($assessment->fresh()->finalized_at)->toBeNull()
        // nothing was deleted or overwritten
        ->and(AssessmentResult::orderBy('id')->get(['id', 'student_id', 'score', 'cbt_attempt_id', 'recorded_at'])->toArray())->toBe($before)
        ->and(CbtAttempt::orderBy('id')->get(['id', 'status', 'score', 'submitted_at'])->toArray())->toBe($attemptsBefore)
        ->and(DB::table('assessment_result_changes')->count())->toBe($changesBefore);

    $event = $fresh->events()->reorder()->latest('id')->first();

    expect($event->event)->toBe('reopened')->and($event->user_id)->toBe($officer->id)
        ->and($event->from_status)->toBe('closed')->and($event->to_status)->toBe('live')
        ->and($event->note)->toBe('A hall lost power during the exam.')
        ->and($event->meta)->toMatchArray(['round' => 1, 'attempts_kept' => 2, 'results_kept' => 2, 'new_ends_at' => null, 'previous_ends_at' => $previousEnd?->toIso8601String()]);
});

it('only lets students without an attempt take a reopened CBT, and never duplicates or changes existing results', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'ada' => $ada, 'bola' => $bola, 'chi' => $chi, 'attempt' => $attempt] = closedCbtScenario();

    expect($cbt->canBeTakenBy($chi->student))->toBeFalse();     // closed

    $cbt->reopen($officer, 'Chi was ill.');
    $cbt = $cbt->fresh();

    expect($cbt->canBeTakenBy($ada->student))->toBeFalse()      // already submitted: one attempt each
        ->and($cbt->canBeTakenBy($bola->student))->toBeFalse()
        ->and($cbt->canBeTakenBy($chi->student))->toBeTrue()
        ->and($cbt->canBeTakenBy(Student::factory()->create()))->toBeFalse();   // not registered

    $attempt($chi->student, 3)->finalize();     // 5 of 5 -> 20 of 20, still provisional
    expect(AssessmentResult::where('student_id', $chi->student_id)->exists())->toBeFalse();

    // closing again finalizes once more, and now also records Chi's result for the first time
    $cbt->close($officer);

    $scores = AssessmentResult::orderBy('student_id')->get()->pluck('score', 'student_id')->map(fn ($s) => (float) $s)->all();

    expect($scores)->toBe([$ada->student_id => 16.0, $bola->student_id => 8.0, $chi->student_id => 20.0])
        ->and(AssessmentResult::count())->toBe(3)
        ->and($cbt->fresh()->assessment->isFinalized())->toBeTrue()->and($cbt->fresh()->status)->toBe('closed');

    // saving an old attempt again changes nothing - there's no observer to react to it
    CbtAttempt::where('student_id', $ada->student_id)->first()->update(['score' => 4]);
    expect(AssessmentResult::count())->toBe(3)->and((float) AssessmentResult::where('student_id', $ada->student_id)->value('score'))->toBe(16.0);

    $cbt->fresh()->reopen($officer, 'Second reopen.');
    expect($cbt->fresh()->reopen_count)->toBe(2)
        ->and($cbt->fresh()->events()->pluck('event')->all())->toBe(['created', 'published', 'closed', 'finalized', 'reopened', 'closed', 'finalized', 'reopened']);
});

it('refuses to reopen unless the CBT is closed, current and given a reason', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'session' => $session] = closedCbtScenario();

    expect(fn () => $cbt->reopen($officer, '   '))->toThrow(DomainException::class, 'reason');

    $session->update(['is_current' => false]);
    AcademicSession::factory()->current()->create(['school_id' => $session->school_id]);   // a new semester started
    expect(fn () => $cbt->fresh()->reopen($officer, 'Reason'))->toThrow(DomainException::class, 'past semester');

    $live = CbtTest::factory()->create(['status' => 'live']);
    expect(fn () => $live->reopen($officer, 'Reason'))->toThrow(DomainException::class, 'closed');

    expect($cbt->fresh()->status)->toBe('closed')->and($cbt->fresh()->reopen_count)->toBe(0);
});

it('lets the Exam Officer or Admin of the CBT\'s school reopen a closed CBT', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'school' => $school, 'user' => $user] = closedCbtScenario();
    $admin = $user(UserRole::Admin, $school);
    $foreignOfficer = $user(UserRole::ExamOfficer, School::factory()->create());

    expect($officer->can('reopen', $cbt))->toBeTrue()
        ->and($admin->can('reopen', $cbt))->toBeTrue()
        ->and($foreignOfficer->can('reopen', $cbt))->toBeFalse();

    $cbt->reopen($officer, 'Reason');

    expect($officer->can('reopen', $cbt->fresh()))->toBeFalse();      // it is live now, nothing to reopen
});

it('lets an Admin update a reopened CBT\'s taking time, recording the change', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'user' => $user, 'school' => $school] = closedCbtScenario();
    $admin = $user(UserRole::Admin, $school);

    $cbt->reopen($officer, 'A hall lost power during the exam.');   // clears ends_at
    $newEnd = now()->addDay()->toIso8601String();

    $cbt->fresh()->reschedule($admin, null, $newEnd);

    $fresh = $cbt->fresh();
    expect($fresh->starts_at)->toBeNull()
        ->and($fresh->ends_at->toIso8601String())->toBe($newEnd);

    $event = $fresh->events()->where('event', 'rescheduled')->first();
    expect($event->event)->toBe('rescheduled')->and($event->user_id)->toBe($admin->id)
        ->and($event->meta['previous_ends_at'])->toBeNull()
        ->and($event->meta['new_ends_at'])->toBe($newEnd);
});

it('refuses to reschedule a draft CBT, since the normal edit form already covers it', function () {
    $cbt = CbtTest::factory()->create(['status' => 'draft']);

    expect(fn () => $cbt->reschedule(User::factory()->create(), null, now()->addDay()->toIso8601String()))
        ->toThrow(DomainException::class, 'draft');
});

it('lets the Admin or Exam Officer of the CBT\'s school download scores, and no one else', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'user' => $user, 'school' => $school] = closedCbtScenario();
    $admin = $user(UserRole::Admin, $school);
    $foreignOfficer = $user(UserRole::ExamOfficer, School::factory()->create());

    $can = fn (User $u) => $u->can('downloadScores', $cbt);

    expect($can($officer))->toBeTrue()
        ->and($can($admin))->toBeTrue()
        ->and($can($foreignOfficer))->toBeFalse()
        ->and(fn () => app(BuildCbtScoreSheet::class)->handle($cbt, $foreignOfficer))->toThrow(AuthorizationException::class);

    // only once the CBT is closed
    $cbt->reopen($officer, 'Reason');
    expect($officer->can('downloadScores', $cbt->fresh()))->toBeFalse();
});

it('builds the score sheet from the stored, finalized results of the students who took the CBT', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closedCbtScenario();

    $sheet = app(BuildCbtScoreSheet::class)->handle($cbt, $officer);

    expect($sheet['rows']->map(fn ($r) => Arr::only($r, ['sn', 'matric', 'name', 'course', 'level', 'cbt', 'type', 'score', 'max']))->all())->toBe([
        ['sn' => 1, 'matric' => 'CSC/1/001', 'name' => 'Ada Obi', 'course' => 'CSC201', 'level' => '200 Level', 'cbt' => 'Mid-semester CBT', 'type' => 'Test', 'score' => 16.0, 'max' => 20.0],
        ['sn' => 2, 'matric' => 'CSC/1/002', 'name' => 'Bola Ige', 'course' => 'CSC201', 'level' => '200 Level', 'cbt' => 'Mid-semester CBT', 'type' => 'Test', 'score' => 8.0, 'max' => 20.0],
    ])
        ->and($sheet)->toMatchArray(['schoolName' => 'Crestwood University', 'registered' => 3, 'withoutResult' => 0, 'reopened' => 0, 'semester' => 'First Semester'])
        ->and($sheet['rows'][0]['percent'])->toBe(80.0);
});

it('still includes every result in the score sheet after cleanup has purged the attempts', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closedCbtScenario();

    // the real production path: cleanup deletes cbt_attempts, which nulls
    // assessment_results.cbt_attempt_id (nullOnDelete) - the score itself
    // must still show up in the sheet after this runs
    app(CloseCbtSession::class)->handle($cbt->fresh(), $officer);

    expect(AssessmentResult::whereNotNull('cbt_attempt_id')->count())->toBe(0); // confirms the column really was nulled

    $sheet = app(BuildCbtScoreSheet::class)->handle($cbt->fresh(), $officer);

    expect($sheet['rows'])->toHaveCount(2)
        ->and($sheet['rows']->pluck('score')->all())->toBe([16.0, 8.0]);
});

it('labels an exam CBT as an exam and lists only finalized attempts with official results', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'chi' => $chi, 'attempt' => $attempt, 'course' => $course, 'school' => $school] = closedCbtScenario('exam');

    // an unregistered student's finalized attempt has no official result, so it is counted but not listed
    $cbt->reopen($officer, 'Late entry');
    $stranger = Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id]);
    $attempt($stranger, 3)->finalize();
    $inProgress = $attempt($chi->student, 1);   // still writing: not finalized, so not a result
    $cbt->fresh()->close($officer);

    $sheet = app(BuildCbtScoreSheet::class)->handle($cbt->fresh(), $officer);

    expect($sheet['type'])->toBe('Exam')->and($sheet['rows']->pluck('type')->unique()->all())->toBe(['Exam'])
        ->and($sheet['rows']->pluck('matric')->all())->toContain('CSC/1/003')     // Chi's attempt was auto-submitted on close
        ->and($sheet['withoutResult'])->toBe(1)->and($sheet['reopened'])->toBe(1)
        ->and($inProgress->fresh()->status)->toBe('auto_submitted');
});

it('exports the score sheet as an A4 PDF and as an Excel file with numeric scores', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closedCbtScenario();
    $sheet = app(BuildCbtScoreSheet::class)->handle($cbt, $officer);

    $html = view('pdf.cbt-score-sheet', $sheet)->render();
    $path = app(GenerateCbtScoreSheetXlsx::class)->handle($sheet);
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect(app(GenerateCbtScoreSheetPdf::class)->handle($sheet)->output())->toStartWith('%PDF')
        ->and($html)->toContain('CBT Score Sheet')->toContain('Crestwood University')->toContain('Matric Number')->toContain('>Score<')
        ->not->toContain('Maximum Score')
        ->toContain('CSC/1/001')->toContain('Mid-semester CBT')->toContain('2 of 3 registered students took this CBT')
        ->and($xml)->toContain('Ada Obi')->toContain('CSC/1/002')->toContain('Score')
        ->not->toContain('Maximum Score')
        ->and($xml)->toContain('<v>16</v>')->toContain('<v>8</v>')
        ->and($xml)->toContain('orientation="landscape" paperSize="9"')
        ->and(BuildCbtScoreSheet::fileName($sheet, 'pdf'))->toBe('cbt-scores-csc201-mid-semester-cbt.pdf');
});

/**
 * The closed CBT's scenario plus a manual test out of 40 for those who came
 * late: Chi scored 30, and Ada (already 16/20 on the CBT) 36. Finalized.
 */
function lateAssessmentScenario(): array
{
    $setup = closedCbtScenario();
    $late = Assessment::factory()->create(['course_id' => $setup['course']->id, 'academic_session_id' => $setup['session']->id, 'title' => 'Late CBT', 'type' => 'test', 'max_score' => 40]);
    AssessmentResult::record($late, $setup['chi'], 30);
    AssessmentResult::record($late, $setup['ada'], 36);
    $late->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);

    return $setup + ['late' => $late->fresh(), 'cbtAssessment' => $setup['cbt']->assessment];
}

it('merges a late assessment into the CBT\'s, converting its marks and keeping the higher mark of a student marked in both', function () {
    ['late' => $late, 'cbtAssessment' => $kept, 'officer' => $officer, 'ada' => $ada, 'chi' => $chi] = lateAssessmentScenario();

    $merge = app(MergeAssessments::class)->handle($late, $kept, 'Late students took it after the CBT closed', $officer);

    $marks = AssessmentResult::query()->where('assessment_id', $kept->id)->get()->keyBy('student_id');
    $chiMark = $marks[$chi->student_id];

    expect(Assessment::find($late->id))->toBeNull()
        ->and($marks)->toHaveCount(3)
        ->and((float) $chiMark->score)->toBe(15.0)
        ->and((float) $marks[$ada->student_id]->score)->toBe(18.0)
        ->and($marks[$ada->student_id]->changes()->get()->last()->only(['old_score', 'new_score', 'source']))->toEqual(['old_score' => '16.00', 'new_score' => '18.00', 'source' => 'merge'])
        ->and($chiMark->changes()->pluck('source')->all())->toBe(['manual', 'merge'])
        ->and($merge->only(['merged_title', 'converted_count', 'dropped_marks']))->toBe(['merged_title' => 'Late CBT', 'converted_count' => 1, 'dropped_marks' => [['student_id' => $ada->student_id, 'score' => '16.00', 'from' => 'Mid-semester CBT']]])
        ->and(AssessmentMerge::count())->toBe(1);
});

it('keeps a merged CBT\'s score sheet and stops it being reopened', function () {
    ['late' => $late, 'cbtAssessment' => $cbtAssessment, 'officer' => $officer, 'cbt' => $cbt] = lateAssessmentScenario();

    app(MergeAssessments::class)->handle($cbtAssessment, $late, 'Keep the late test as the one assessment', $officer);
    $cbt = $cbt->fresh();

    expect($cbt->merged_into_assessment_id)->toBe($late->id)
        ->and($officer->can('reopen', $cbt))->toBeFalse()
        ->and(fn () => $cbt->reopen($officer, 'more students'))->toThrow(DomainException::class, 'merged into another assessment')
        ->and(app(BuildCbtScoreSheet::class)->handle($cbt, $officer)['rows']->pluck('matric')->all())->toBe(['CSC/1/002']) // Ada's late 36/40 beats her CBT 32/40
        ->and($cbt->events()->get()->last()->event)->toBe('merged');
});

it('refuses to merge assessments of different types, not finalized, or without a reason', function () {
    ['late' => $late, 'cbtAssessment' => $kept, 'officer' => $officer, 'course' => $course, 'session' => $session] = lateAssessmentScenario();
    $exam = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Exam', 'type' => 'exam', 'max_score' => 60, 'status' => Assessment::STATUS_FINALIZED]);
    $merge = app(MergeAssessments::class);

    expect(fn () => $merge->handle($exam, $kept, 'Wrong one', $officer))->toThrow(DomainException::class, 'A test and an exam can\'t be merged')
        ->and(fn () => $merge->handle($late, $kept, 'x', $officer))->toThrow(DomainException::class, 'Give a reason');

    $late->update(['status' => Assessment::STATUS_OPEN]);

    expect(fn () => $merge->handle($late->fresh(), $kept, 'Late students', $officer))->toThrow(DomainException::class, 'is not finalized')
        ->and(AssessmentResult::query()->where('assessment_id', $late->id)->count())->toBe(2);
});
