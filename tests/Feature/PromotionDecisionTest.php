<?php

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\BuildPromotionReports;
use App\Actions\Results\CompileResultBatch;
use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\EvaluatePromotions;
use App\Actions\Results\GeneratePromotionReports;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\ManagePromotionDecisions;
use App\Actions\Results\ResultBatchLifecycle;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\SavePromotionRuleSet;
use App\Actions\Results\SaveResultPolicyVersion;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Level;
use App\Models\ProgressionPath;
use App\Models\PromotionDecision;
use App\Models\ResultCompilation;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentLevelHistory;
use App\Models\User;
use App\Models\UserRole;
use OpenSpout\Reader\XLSX\Reader;

/**
 * A Degree department on a 100L → 200L path (200L final) with the
 * University 5-point policy and its promotion rules (Promote at CGPA 1.00,
 * Withdraw after a probation year, otherwise Probation) from 2025/2026, both
 * semesters of 2025/2026 and the first of 2026/2027, and two students on the
 * level asked for.
 *
 * @return array<string, mixed>
 */
function promotionSchool(string $level = '100L'): array
{
    $school = School::factory()->create();

    foreach (['100L', '200L'] as $i => $code) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $code, 'programme_type' => 'degree', 'sort_order' => $i + 1]);
    }

    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Grace Admin']);
    $version = app(CreateResultPolicyFromTemplate::class)->handle($school->id, GradingSchemeTemplates::UNIVERSITY_5_POINT, 'degree', $admin);
    $version = app(SaveResultPolicyVersion::class)->handle($version->policy, $version, [...$version->only(['grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'max_moderation_delta', 'failed_electives_outstanding', 'missing_score_policy'])], $admin);
    $schemes = app(SaveGradingScheme::class);
    $schemes->handle($school->id, $version->gradingScheme, $schemes->current($version->gradingScheme), true, $admin);
    $rules = app(SavePromotionRuleSet::class);
    $rules->handle($school->id, $version->promotionRuleSet, $rules->current($version->promotionRuleSet), true, $admin);
    app(ActivateResultPolicyVersion::class)->handle($version, '2025/2026', $admin);

    $path = ProgressionPath::factory()->create(['school_id' => $school->id]);
    $path->setLevels(['100L', '200L']);
    $department = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree', 'code' => 'CSC', 'progression_path_id' => $path->id]);

    $first = AcademicSession::factory()->create(['school_id' => $school->id, 'name' => '2025/2026 First', 'academic_year' => '2025/2026', 'semester' => 'first', 'is_current' => false]);
    $second = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2025/2026 Second', 'academic_year' => '2025/2026', 'semester' => 'second']);
    $next = AcademicSession::factory()->create(['school_id' => $school->id, 'name' => '2026/2027 First', 'academic_year' => '2026/2027', 'semester' => 'first', 'is_current' => false]);

    $student = fn (string $matric) => Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => $level, 'matric_number' => $matric, 'name' => "Student {$matric}"]);

    return [
        'school' => $school, 'admin' => $admin, 'department' => $department, 'level' => $level,
        'first' => $first, 'second' => $second, 'next' => $next,
        'ada' => $student('P/001'), 'bola' => $student('P/002'),
        'officer' => User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer, 'name' => 'Sam Officer']),
    ];
}

/**
 * One 3-unit core course of the level in a semester, every student
 * registered, marked [matric => [ca out of 30, exam out of 70]], compiled.
 */
function promotionSemester(array $s, AcademicSession $session, array $marks): ResultCompilation
{
    $course = Course::factory()->create(['school_id' => $s['school']->id, 'department_id' => $s['department']->id, 'code' => 'CSC'.substr($s['level'], 0, 1).$session->id.random_int(10, 99), 'credit_units' => 3, 'level_code' => $s['level'], 'is_elective' => false]);
    $ca = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA', 'max_score' => 30]);
    $exam = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Exam', 'type' => Assessment::TYPE_EXAM, 'max_score' => 70]);

    foreach ($marks as $matric => [$caMark, $examMark]) {
        $registration = CourseRegistration::factory()->approved()->create(['student_id' => Student::query()->where('matric_number', $matric)->value('id'), 'course_id' => $course->id, 'academic_session_id' => $session->id]);
        AssessmentResult::record($ca, $registration, $caMark);
        AssessmentResult::record($exam, $registration, $examMark);
    }

    Assessment::query()->whereIn('id', [$ca->id, $exam->id])->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);

    return app(CompileResultBatch::class)->handle($session, $s['department'], $s['level'], $s['admin']);
}

/**
 * Both semesters of 2025/2026 compiled and finalized: Ada passes with A
 * (CGPA 5.00), Bola fails with F (CGPA 0.00).
 *
 * @return array<int, ResultCompilation>
 */
function promotionYear(array $s): array
{
    $batches = [];

    foreach ([$s['first'], $s['second']] as $session) {
        $batch = promotionSemester($s, $session, ['P/001' => [20, 50], 'P/002' => [10, 20]]);
        app(ResultBatchLifecycle::class)->submitApproveAndFinalize($batch, $s['admin']);
        $batches[] = $batch->fresh();
    }

    return $batches;
}

function promotions(): ManagePromotionDecisions
{
    return app(ManagePromotionDecisions::class);
}

function decisionFor(Student $student): PromotionDecision
{
    return PromotionDecision::query()->current()->where('student_id', $student->id)->sole();
}

it('recommends each student\'s promotion once every semester of the year is finalized, saying why', function () {
    $s = promotionSchool();

    $first = promotionSemester($s, $s['first'], ['P/001' => [20, 50], 'P/002' => [10, 20]]);
    app(ResultBatchLifecycle::class)->submitApproveAndFinalize($first, $s['admin']);

    expect(PromotionDecision::count())->toBe(0)
        ->and(fn () => app(EvaluatePromotions::class)->handle($s['department'], '100L', '2025/2026'))->toThrow(DomainException::class, '2025/2026 Second: not compiled');

    $second = promotionSemester($s, $s['second'], ['P/001' => [20, 50], 'P/002' => [10, 20]]);
    app(ResultBatchLifecycle::class)->submitApproveAndFinalize($second, $s['admin']);

    $ada = decisionFor($s['ada']);
    $bola = decisionFor($s['bola']);

    expect($ada->only(['status', 'recommended_outcome', 'recommended_movement', 'rule_number', 'is_final_level', 'level_code']))
        ->toBe(['status' => 'recommended', 'recommended_outcome' => 'promote', 'recommended_movement' => 'next', 'rule_number' => 1, 'is_final_level' => false, 'level_code' => '100L'])
        ->and($ada->facts)->toMatchArray(['cgpa' => '5.00', 'year_registered_units' => 6, 'year_earned_units' => 6, 'outstanding_units' => 0, 'previous_outcome' => null, 'semesters' => 2])
        ->and($ada->criteria_report[0]['criteria'][0])->toBe(['criterion' => 'min_cgpa', 'required' => 'at least 1.00', 'actual' => '5.00', 'held' => true])
        // Bola: CGPA 0.00, no probation last year, so the last rule (Probation, still moves up)
        ->and($bola->only(['recommended_outcome', 'recommended_movement', 'rule_number']))->toBe(['recommended_outcome' => 'probation', 'recommended_movement' => 'next', 'rule_number' => 3])
        ->and(count($bola->facts['outstanding']))->toBe(2)
        ->and($ada->outcomes)->toHaveKeys(['promote', 'withdraw', 'probation']);
});

it('applies approved promotions only in the next academic year, moving the student and recording why', function () {
    $s = promotionSchool();
    promotionYear($s);

    $result = promotions()->approveMany(PromotionDecision::query()->current()->with('student')->get(), $s['officer']);

    expect($result)->toBe(['done' => 2, 'skipped' => []])
        ->and(fn () => promotions()->apply(decisionFor($s['ada']), $s['admin']))->toThrow(DomainException::class, 'once the current session is in 2026/2027');

    $s['next']->update(['is_current' => true]);
    $applied = promotions()->applyMany(PromotionDecision::query()->current()->with('student')->get(), $s['admin']);
    $history = StudentLevelHistory::query()->where('student_id', $s['ada']->id)->latest('id')->first();

    expect($applied)->toBe(['done' => 2, 'skipped' => []])
        ->and($s['ada']->fresh()->only(['level', 'academic_status']))->toBe(['level' => '200L', 'academic_status' => 'active'])
        ->and($s['bola']->fresh()->level)->toBe('200L') // probation still moves up
        ->and($history->only(['from_level_code', 'to_level_code', 'academic_year', 'promotion_decision_id', 'reason']))
        ->toBe(['from_level_code' => '100L', 'to_level_code' => '200L', 'academic_year' => '2026/2027', 'promotion_decision_id' => decisionFor($s['ada'])->id, 'reason' => 'Promotion 2025/2026: Promote'])
        ->and(decisionFor($s['ada'])->status)->toBe('applied')
        ->and(fn () => promotions()->apply(decisionFor($s['ada']), $s['admin']))->toThrow(DomainException::class, 'This decision is applied.');
});

it('promotes automatically when the year is finalized while a session of the next year is current', function () {
    $s = promotionSchool();
    $s['next']->update(['is_current' => true]);

    promotionYear($s);

    expect($s['ada']->fresh()->level)->toBe('200L')
        ->and($s['bola']->fresh()->level)->toBe('200L') // probation still moves up
        ->and(decisionFor($s['ada'])->only(['status', 'decided_by', 'applied_by']))->toBe(['status' => 'applied', 'decided_by' => $s['admin']->id, 'applied_by' => $s['admin']->id]);
});

it('waits for a session of the next year to be made current, then applies the recommendations a person has not rejected', function () {
    $s = promotionSchool();
    promotionYear($s);

    expect(decisionFor($s['ada'])->status)->toBe('recommended')
        ->and($s['ada']->fresh()->level)->toBe('100L');

    promotions()->reject(decisionFor($s['bola']), 'Repeats the level.', $s['admin']);

    // without a signed-in Admin or Exam Officer (e.g. a seeder), making it current applies nothing
    $s['next']->update(['is_current' => true]);
    $s['second']->update(['is_current' => true]);

    expect($s['ada']->fresh()->level)->toBe('100L');

    $this->actingAs($s['officer']);
    $s['next']->fresh()->update(['is_current' => true]);

    expect($s['ada']->fresh()->level)->toBe('200L')
        ->and(decisionFor($s['ada'])->only(['status', 'applied_by']))->toBe(['status' => 'applied', 'applied_by' => $s['officer']->id])
        ->and($s['bola']->fresh()->level)->toBe('100L')
        ->and(decisionFor($s['bola'])->status)->toBe('rejected');
});

it('overrides the recommendation only with a reason and an outcome the rules have, applying it the same way', function () {
    $s = promotionSchool();
    promotionYear($s);
    $bola = decisionFor($s['bola']);

    expect(fn () => promotions()->approve($bola, $s['admin'], 'withdraw'))->toThrow(DomainException::class, 'Say why')
        ->and(fn () => promotions()->approve($bola, $s['admin'], 'repeat', 'x'))->toThrow(DomainException::class, 'no "Repeat the level" outcome');

    promotions()->approve($bola, $s['admin'], 'withdraw', 'Asked to leave the programme');
    $s['next']->update(['is_current' => true]);
    promotions()->apply($bola->fresh(), $s['admin']);

    expect($bola->fresh()->only(['final_outcome', 'final_movement', 'final_status', 'override_reason', 'status']))
        ->toBe(['final_outcome' => 'withdraw', 'final_movement' => 'none', 'final_status' => 'withdrawn', 'override_reason' => 'Asked to leave the programme', 'status' => 'applied'])
        ->and($s['bola']->fresh()->only(['level', 'academic_status']))->toBe(['level' => '100L', 'academic_status' => 'withdrawn'])
        ->and(StudentLevelHistory::query()->where('promotion_decision_id', $bola->id)->sole()->only(['from_level_code', 'to_level_code']))->toBe(['from_level_code' => '100L', 'to_level_code' => '100L']);
});

it('graduates only a Promote on the final level; anything else that moves up stays there, and warns about core courses never taken', function () {
    $s = promotionSchool('200L');
    Course::factory()->create(['school_id' => $s['school']->id, 'department_id' => $s['department']->id, 'code' => 'CSC299', 'level_code' => '200L', 'is_elective' => false]);
    promotionYear($s);

    $ada = decisionFor($s['ada']);
    $bola = decisionFor($s['bola']);

    expect([$ada->recommended_movement, $bola->recommended_movement])->toBe(['graduate', 'final_stay'])
        ->and($ada->warnings)->toBe(['No record of core course CSC299 (200L) from this student\'s path.']);

    promotions()->approveMany([$ada, $bola], $s['admin']);
    $s['next']->update(['is_current' => true]);
    promotions()->applyMany(PromotionDecision::query()->current()->with('student')->get(), $s['admin']);

    expect($s['ada']->fresh()->only(['level', 'academic_status']))->toBe(['level' => '200L', 'academic_status' => 'graduated'])
        ->and($s['bola']->fresh()->only(['level', 'academic_status']))->toBe(['level' => '200L', 'academic_status' => 'active']);
});

it('leaves a decision alone when nothing changed, supersedes it when the results change, and never re-applies one applied', function () {
    $s = promotionSchool();
    [, $second] = promotionYear($s);
    $lifecycle = app(ResultBatchLifecycle::class);
    $original = decisionFor($s['bola']);

    // reopened: nothing can be decided until it is finalized again
    $lifecycle->reopen($second, 'Check', $s['admin']);

    expect(fn () => promotions()->approve($original, $s['admin']))->toThrow(DomainException::class, 'no longer finalized');

    app(CompileResultBatch::class)->handle($s['second'], $s['department'], '100L', $s['admin']);
    $lifecycle->submitApproveAndFinalize($second->fresh(), $s['admin']);

    expect(decisionFor($s['bola'])->id)->toBe($original->id);

    // applied, then the results change: superseded with a new recommendation that can't be applied again
    promotions()->approve($original, $s['admin']);
    $s['next']->update(['is_current' => true]);
    promotions()->apply($original->fresh(), $s['admin']);

    $lifecycle->reopen($second->fresh(), 'Re-marked', $s['admin']);
    AssessmentResult::query()->whereHas('registration', fn ($query) => $query->where('student_id', $s['bola']->id)->where('academic_session_id', $s['second']->id))->update(['score' => 30]);
    app(CompileResultBatch::class)->handle($s['second'], $s['department'], '100L', $s['admin']);
    $lifecycle->submitApproveAndFinalize($second->fresh(), $s['admin']);

    $replacement = decisionFor($s['bola']);

    // Bola is on 200L now but stays in the 100L batch compiled again: F then B (60) = (0 + 12) / 6 = 2.00
    expect($replacement->id)->not->toBe($original->id)
        ->and($replacement->only(['recommended_outcome', 'level_code']))->toBe(['recommended_outcome' => 'promote', 'level_code' => '100L'])
        ->and($replacement->facts)->toMatchArray(['cgpa' => '2.00', 'semesters' => 2])
        ->and($replacement->supersedes_id)->toBe($original->id)
        ->and($original->fresh()->only(['status', 'is_current']))->toBe(['status' => 'applied', 'is_current' => null])
        ->and($original->fresh()->displayStatus())->toBe('superseded')
        ->and($original->fresh()->applied_at)->not->toBeNull()
        ->and(fn () => promotions()->approve($original, $s['admin']))->toThrow(DomainException::class, 'superseded');

    promotions()->approve($replacement, $s['admin']);

    expect(fn () => promotions()->apply($replacement->fresh(), $s['admin']))->toThrow(DomainException::class, 'already applied before the results changed');
});

it('lets only the Admin and the Exam Officer of the school decide', function () {
    $s = promotionSchool();
    promotionYear($s);
    $elsewhere = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);

    expect(fn () => promotions()->approve(decisionFor($s['ada']), $elsewhere))->toThrow(DomainException::class, 'Only the Admin or the Exam Officer')
        ->and(fn () => promotions()->reject(decisionFor($s['ada']), '', $s['admin']))->toThrow(DomainException::class, 'Say why it is rejected.');
});

it('lists the year\'s promotion decisions by status before a batch is reopened', function () {
    $s = promotionSchool();
    [, $second] = promotionYear($s);
    promotions()->approve(decisionFor($s['ada']), $s['admin']);

    expect(app(ResultBatchLifecycle::class)->reopenPreview($second))->toMatchArray(['promotions' => ['approved' => 1, 'recommended' => 1], 'graduations' => 0]);
});

it('lists the year\'s promotions by outcome, with graduating students\' classes, provisional until all are decided', function () {
    $s = promotionSchool('200L');
    promotionYear($s);
    $build = app(BuildPromotionReports::class);

    expect($build->promotionList($s['department'], '200L', '2025/2026'))->toMatchArray(['isFinal' => false, 'undecided' => 2]);

    promotions()->approveMany(PromotionDecision::query()->current()->with('student')->get(), $s['admin']);
    $list = $build->promotionList($s['department'], '200L', '2025/2026');

    expect($list['isFinal'])->toBeTrue()
        ->and($list['groups']->pluck('label')->all())->toBe(['Promote', 'Probation'])
        ->and($list['groups'][0]['rows'][0])->toMatchArray(['matric' => 'P/001', 'cgpa' => '5.00', 'class' => 'First Class', 'effect' => 'Graduates', 'status' => 'Approved'])
        ->and($list['groups'][1]['rows'][0])->toMatchArray(['matric' => 'P/002', 'class' => null, 'effect' => 'Stays on the final level: not promoted'])
        ->and($list['summary'])->toBe(['students' => 2, 'outcomes' => ['Promote' => 1, 'Probation' => 1], 'classes' => ['First Class' => 1]])
        ->and(fn () => $build->promotionList($s['department'], '200L', '2024/2025'))->toThrow(DomainException::class, 'No promotions have been worked out');
});

it('lists each student\'s failed and outstanding courses and how many students owe each course, as PDF and Excel', function () {
    $s = promotionSchool();
    promotionYear($s);

    $list = app(BuildPromotionReports::class)->outstandingList($s['department'], '100L', '2025/2026');
    $reports = app(GeneratePromotionReports::class);
    $pdf = $reports->pdf(GeneratePromotionReports::OUTSTANDING, $s['department'], '100L', '2025/2026')->output();
    $listPdf = $reports->pdf(GeneratePromotionReports::PROMOTION_LIST, $s['department'], '100L', '2025/2026')->output();
    $path = $reports->xlsx(GeneratePromotionReports::OUTSTANDING, $s['department'], '100L', '2025/2026');

    $reader = new Reader;
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }

    $reader->close();
    @unlink($path);

    // only Bola failed: both semesters' courses, 3 units each
    expect($list['rows'])->toHaveCount(1)
        ->and($list['rows'][0])->toMatchArray(['matric' => 'P/002', 'outstandingUnits' => 6])
        ->and($list['rows'][0]['failed'])->toHaveCount(2)
        ->and($list['courses']->pluck('students')->all())->toBe([1, 1])
        ->and([$pdf, $listPdf])->each->toStartWith('%PDF')
        ->and($sheets['Students'][2][0])->toStartWith('Provisional: 2 not yet decided')
        ->and(end($sheets['Students']))->toBe(['P/002', 'Student P/002', implode(', ', $list['rows'][0]['failed']), implode(', ', $list['rows'][0]['outstanding']), 6])
        ->and(count($sheets['Courses']))->toBe(3);
});
