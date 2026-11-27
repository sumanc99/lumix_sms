<?php

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\BuildBroadsheet;
use App\Actions\Results\CheckCompileReadiness;
use App\Actions\Results\CompileResultBatch;
use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\DuplicateResultPolicyVersion;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\GenerateBroadsheet;
use App\Actions\Results\GenerateOpeningBalanceXlsx;
use App\Actions\Results\GenerateStudentRecord;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\ManageCourseEquivalences;
use App\Actions\Results\ManageOpeningBalance;
use App\Actions\Results\ManageScoreAdjustments;
use App\Actions\Results\RescaleAssessment;
use App\Actions\Results\ResultBatchLifecycle;
use App\Actions\Results\ResultsNotReady;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\SavePromotionRuleSet;
use App\Actions\Results\SaveResultPolicyVersion;
use App\Actions\Results\UpdateSchoolResultSettings;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\CourseResult;
use App\Models\Department;
use App\Models\GradingScheme;
use App\Models\Level;
use App\Models\OpeningBalance;
use App\Models\ProgressionPath;
use App\Models\PromotionRuleSet;
use App\Models\ResultCompilation;
use App\Models\ResultPolicyVersion;
use App\Models\School;
use App\Models\SchoolResultSetting;
use App\Models\ScoreAdjustment;
use App\Models\ScoreAdjustmentBatch;
use App\Models\SemesterResult;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Policies\StudentPolicy;
use Illuminate\Database\QueryException;
use OpenSpout\Reader\XLSX\Reader;

/**
 * A Degree department (CSC) on a 100L-400L path with the University 5-point
 * policy in force from 2025/2026, the current session 2026/2027 first
 * semester, a previous one (2025/2026 second), and two 200L students.
 *
 * @return array<string, mixed>
 */
function compileSchool(string $missingScorePolicy = 'incomplete'): array
{
    $school = School::factory()->create();

    foreach (['100L', '200L', '300L', '400L'] as $i => $code) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $code, 'programme_type' => 'degree', 'sort_order' => $i + 1]);
    }

    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Grace Admin']);
    $version = app(CreateResultPolicyFromTemplate::class)->handle($school->id, GradingSchemeTemplates::UNIVERSITY_5_POINT, 'degree', $admin);
    $version = app(SaveResultPolicyVersion::class)->handle($version->policy, $version, [...$version->only(['grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'max_moderation_delta', 'failed_electives_outstanding']), 'missing_score_policy' => $missingScorePolicy], $admin);
    $schemes = app(SaveGradingScheme::class);
    $schemes->handle($school->id, $version->gradingScheme, $schemes->current($version->gradingScheme), true, $admin);
    $rules = app(SavePromotionRuleSet::class);
    $rules->handle($school->id, $version->promotionRuleSet, $rules->current($version->promotionRuleSet), true, $admin);
    app(ActivateResultPolicyVersion::class)->handle($version, '2025/2026', $admin);

    $path = ProgressionPath::factory()->create(['school_id' => $school->id]);
    $path->setLevels(['100L', '200L', '300L', '400L']);
    $csc = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree', 'code' => 'CSC', 'progression_path_id' => $path->id]);

    $previous = AcademicSession::factory()->create(['school_id' => $school->id, 'name' => '2025/2026 Second', 'academic_year' => '2025/2026', 'semester' => 'second', 'is_current' => false]);
    $current = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2026/2027 First', 'academic_year' => '2026/2027', 'semester' => 'first']);

    $student = fn (string $matric) => Student::factory()->create(['school_id' => $school->id, 'department_id' => $csc->id, 'level' => '200L', 'matric_number' => $matric, 'name' => "Student {$matric}"]);
    $course = fn (string $code, int $units, bool $elective = false) => Course::factory()->create(['school_id' => $school->id, 'department_id' => $csc->id, 'code' => $code, 'credit_units' => $units, 'level_code' => '200L', 'is_elective' => $elective]);

    return [
        'school' => $school, 'admin' => $admin, 'csc' => $csc, 'previous' => $previous, 'current' => $current, 'version' => $version,
        'ada' => $student('M/001'), 'bola' => $student('M/002'),
        'csc201' => $course('CSC201', 3), 'csc203' => $course('CSC203', 2), 'csc205' => $course('CSC205', 2, true),
    ];
}

/**
 * Registers a student for a course in a session, approved.
 */
function register(Student $student, Course $course, AcademicSession $session): CourseRegistration
{
    return CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);
}

/**
 * CA out of 30 and an exam out of 70 for a course, with marks
 * [registration id => [ca, exam]] (null = absent, missing key = no mark),
 * then finalized unless asked not to.
 *
 * @param  array<int, array{0: ?float, 1?: ?float}>  $marks
 */
function assess(Course $course, AcademicSession $session, array $marks, bool $finalize = true, array $maximums = [30, 70]): void
{
    $ca = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA', 'max_score' => $maximums[0]]);
    $exam = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Exam', 'type' => Assessment::TYPE_EXAM, 'max_score' => $maximums[1]]);

    foreach ($marks as $registrationId => $scores) {
        $registration = CourseRegistration::find($registrationId);

        foreach ([$ca, $exam] as $i => $assessment) {
            if (array_key_exists($i, $scores)) {
                AssessmentResult::record($assessment, $registration, $scores[$i]);
            }
        }
    }

    if ($finalize) {
        Assessment::query()->whereIn('id', [$ca->id, $exam->id])->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);
    }
}

function compile(array $setup, ?AcademicSession $session = null): ResultCompilation
{
    return app(CompileResultBatch::class)->handle($session ?? $setup['current'], $setup['csc'], '200L', $setup['admin']);
}

function readiness(array $setup, ?AcademicSession $session = null): array
{
    return app(CheckCompileReadiness::class)->handle($session ?? $setup['current'], $setup['csc'], '200L');
}

it('compiles each student\'s grades, semester GPA and CGPA with the policy in force, and records it', function () {
    $setup = compileSchool();
    $s = $setup['current'];
    [$a1, $a2, $a3] = [register($setup['ada'], $setup['csc201'], $s), register($setup['ada'], $setup['csc203'], $s), register($setup['ada'], $setup['csc205'], $s)];
    $b1 = register($setup['bola'], $setup['csc201'], $s);
    assess($setup['csc201'], $s, [$a1->id => [20, 52], $b1->id => [10, 29.5]]); // Ada 72 (A), Bola 39.5 -> 40 (E)
    assess($setup['csc203'], $s, [$a2->id => [15, 40]]);                       // 55 (C)
    assess($setup['csc205'], $s, [$a3->id => [5, 30]]);                        // 35 (F)

    $batch = compile($setup);
    $ada = SemesterResult::query()->where('student_id', $setup['ada']->id)->sole();
    $grades = $ada->courseResults->pluck('grade', 'course_code')->all();

    // (3x5 + 2x3 + 2x0) / 7 = 3.00
    expect($batch->only(['status', 'level_code', 'semester_order', 'result_policy_version_id']))->toBe(['status' => 'compiled', 'level_code' => '200L', 'semester_order' => 20261, 'result_policy_version_id' => $setup['version']->id])
        ->and($batch->policy_hash)->toHaveLength(64)
        ->and($grades)->toBe(['CSC201' => 'A', 'CSC203' => 'C', 'CSC205' => 'F'])
        ->and($ada->only(['tcr', 'tce', 'tcf', 'ctcr', 'ctce']))->toBe(['tcr' => 7, 'tce' => 5, 'tcf' => 2, 'ctcr' => 7, 'ctce' => 5])
        ->and([(float) $ada->gpa, (float) $ada->cgpa])->toBe([3.0, 3.0])
        ->and(CourseResult::query()->where('course_registration_id', $b1->id)->sole()->only(['grade', 'is_pass']))->toBe(['grade' => 'E', 'is_pass' => true])
        ->and((float) CourseResult::query()->where('course_registration_id', $b1->id)->value('rounded_score'))->toBe(40.0)
        ->and($ada->courseResults->firstWhere('course_code', 'CSC205')->only(['is_elective', 'course_title', 'credit_units']))->toBe(['is_elective' => true, 'course_title' => $setup['csc205']->title, 'credit_units' => 2])
        ->and($batch->events()->sole()->only(['event', 'by']))->toBe(['event' => 'compiled', 'by' => 'Grace Admin']);
});

it('carries the opening balance and earlier semesters into the CGPA, counting a repeat by the policy', function () {
    $setup = compileSchool();
    [$previous, $current] = [$setup['previous'], $setup['current']];
    OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['ada']->id, 'ctcr' => 20, 'ctce' => 20, 'ctgp' => '80.00', 'computed_cgpa' => '4.00']);

    // last semester: failed CSC203
    $old = register($setup['ada'], $setup['csc203'], $previous);
    assess($setup['csc203'], $previous, [$old->id => [10, 20]]); // 30 (F)
    compile($setup, $previous);

    // this semester: passed it on the retake
    $retake = register($setup['ada'], $setup['csc203'], $current);
    assess($setup['csc203'], $current, [$retake->id => [25, 50]]); // 75 (A)
    compile($setup);

    $results = SemesterResult::query()->where('student_id', $setup['ada']->id)->orderBy('semester_order')->get();

    // last semester: (80 + 0) / 22 = 3.64; this one, the fail replaced: (80 + 10) / 22 = 4.09
    expect([(float) $results[0]->cgpa, $results[0]->ctcr])->toBe([3.64, 22])
        ->and([(float) $results[1]->gpa, (float) $results[1]->cgpa, $results[1]->ctcr, $results[1]->ctce])->toBe([5.0, 4.09, 22, 22]);
});

it('treats equivalent courses as one when a student repeats across departments', function () {
    $setup = compileSchool();
    $other = Department::factory()->create(['school_id' => $setup['school']->id, 'programme_type' => 'degree']);
    $theirs = Course::factory()->create(['school_id' => $setup['school']->id, 'department_id' => $other->id, 'code' => 'GST101-X', 'credit_units' => 2, 'level_code' => '100L']);
    $ours = Course::factory()->create(['school_id' => $setup['school']->id, 'department_id' => $setup['csc']->id, 'code' => 'GST101', 'credit_units' => 2, 'level_code' => '100L']);
    app(ManageCourseEquivalences::class)->create($setup['school']->id, 'Use of English', 'degree', [$ours->id, $theirs->id], 'Same course', $setup['admin']);

    $old = register($setup['ada'], $theirs, $setup['previous']);
    assess($theirs, $setup['previous'], [$old->id => [5, 10]]);
    compile($setup, $setup['previous']);
    $retake = register($setup['ada'], $ours, $setup['current']);
    assess($ours, $setup['current'], [$retake->id => [20, 40]]);
    compile($setup);

    expect(SemesterResult::query()->where('academic_session_id', $setup['current']->id)->value('ctcr'))->toBe(2);
});

it('counts a recorded absence as 0 and, under the "fail" policy, a missing mark too', function () {
    $setup = compileSchool('fail');
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [null]]); // CA absent, exam not recorded

    expect(readiness($setup)['warnings'])->toContain('CSC201: 1 student(s) have a missing mark, counted as 0: M/001.');

    compile($setup);

    expect(CourseResult::query()->sole()->only(['grade', 'missing_marks']))->toBe(['grade' => 'F', 'missing_marks' => 1]);
});

it('refuses to compile until everything is ready, saying what is not', function () {
    $setup = compileSchool();
    $s = $setup['current'];
    $a = register($setup['ada'], $setup['csc201'], $s);
    $b = register($setup['bola'], $setup['csc201'], $s);
    $c = register($setup['ada'], $setup['csc203'], $s);
    assess($setup['csc201'], $s, [$a->id => [20, 50]], finalize: false);       // not finalized, Bola's marks missing
    assess($setup['csc203'], $s, [$c->id => [20, 50]], maximums: [30, 60]);    // adds up to 90
    $late = Student::factory()->create(['school_id' => $setup['school']->id, 'department_id' => $setup['csc']->id, 'level' => '200L', 'name' => 'Late Student', 'matric_number' => 'M/009']);
    CourseRegistrationSubmission::forStudent($late, $s)->update(['status' => CourseRegistrationSubmission::SUBMITTED]);
    OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['bola']->id, 'ctcr' => 10, 'ctce' => 10, 'ctgp' => '30', 'issued_cgpa' => '3.50', 'computed_cgpa' => '3.00', 'cgpa_matches' => false]);

    $blocks = implode(' | ', readiness($setup)['blocks']);

    expect($blocks)
        ->toContain('CSC201: "CA" is not finalized.')
        ->toContain('CSC201: 1 student(s) have a missing mark (M/002)')
        ->toContain('CSC203: the assessments add up to 90.00 marks, not the course total of 100.00.')
        ->toContain('Late Student (M/009): course list still awaiting review.')
        ->toContain('Student M/002 (M/002): the school\'s CGPA on their opening balance differs');

    expect(fn () => compile($setup))->toThrow(ResultsNotReady::class)
        ->and(ResultCompilation::count())->toBe(0)
        ->and(SemesterResult::count())->toBe(0);
});

it('changes a finalized assessment\'s maximum, converting its marks and recording each change, so the course can compile', function () {
    $setup = compileSchool();
    $a = register($setup['ada'], $setup['csc203'], $setup['current']);
    $b = register($setup['bola'], $setup['csc203'], $setup['current']);
    assess($setup['csc203'], $setup['current'], [$a->id => [20, 56], $b->id => [10, null]], maximums: [30, 100]);
    $exam = Assessment::query()->where('title', 'Exam')->sole();

    $changed = app(RescaleAssessment::class)->handle($exam, '70', 'The exam counts out of 70', $setup['admin']);

    $mark = AssessmentResult::query()->where('assessment_id', $exam->id)->where('student_id', $setup['ada']->id)->sole();

    expect($changed)->toBe(1)
        ->and((float) $exam->fresh()->max_score)->toBe(70.0)
        ->and($exam->fresh()->isFinalized())->toBeTrue()
        ->and((float) $mark->score)->toBe(39.2)
        ->and($mark->changes()->latest('id')->first()->only(['source', 'changed_by']))->toBe(['source' => 'rescale', 'changed_by' => $setup['admin']->id])
        ->and(AssessmentResult::query()->where('assessment_id', $exam->id)->where('student_id', $setup['bola']->id)->value('score'))->toBeNull()
        ->and(readiness($setup)['blocks'])->toBe([]);
});

it('refuses to change a maximum under locked results, without a reason, or for staff of another school', function () {
    $setup = compileSchool();
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]]);
    $exam = Assessment::query()->where('title', 'Exam')->sole();
    $otherSchoolAdmin = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);
    $rescale = app(RescaleAssessment::class);

    expect(fn () => $rescale->handle($exam, '60', 'x', $setup['admin']))->toThrow(DomainException::class, 'Give a reason')
        ->and(fn () => $rescale->handle($exam, '0', 'Exam is out of 0', $setup['admin']))->toThrow(DomainException::class, 'more than 0')
        ->and(fn () => $rescale->handle($exam, '60', 'Exam is out of 60', $otherSchoolAdmin))->toThrow(DomainException::class, 'Only the Admin or the Exam Officer');

    compile($setup);

    expect(fn () => $rescale->handle($exam->fresh(), '60', 'Exam is out of 60', $setup['admin']))->toThrow(DomainException::class, ResultCompilation::LOCKED_MESSAGE)
        ->and((float) $exam->fresh()->max_score)->toBe(70.0);
});

it('refuses without a progression path or a policy in force, and warns about students left out', function () {
    $setup = compileSchool();
    $setup['csc']->update(['progression_path_id' => null]);
    $early = AcademicSession::factory()->create(['school_id' => $setup['school']->id, 'academic_year' => '2024/2025', 'semester' => 'first', 'is_current' => false]);

    $ready = readiness($setup, $early);

    expect(implode(' | ', $ready['blocks']))->toContain('has no progression path')->toContain('No result policy is in force for Degree in 2024/2025')
        ->and(implode(' | ', $ready['warnings']))->toContain('Student M/001 (M/001) has no approved courses this session and is left out.');
});

it('compiles again while only compiled, replacing the results, and not once submitted', function () {
    $setup = compileSchool();
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]]);
    $batch = compile($setup);
    $first = SemesterResult::query()->sole()->id;

    compile($setup);

    expect(SemesterResult::query()->sole()->id)->not->toBe($first)
        ->and(CourseResult::count())->toBe(1)
        ->and($batch->events()->pluck('event')->all())->toBe(['recompiled', 'compiled']);

    $batch->update(['status' => ResultCompilation::SUBMITTED]);

    expect(fn () => compile($setup))->toThrow(DomainException::class, 'have been submitted, so they can\'t be compiled again');
});

it('keeps a registration that has a result', function () {
    $setup = compileSchool();
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]]);
    compile($setup);

    // marks protect it too (A0); the result's own key stops even a bypassing delete
    AssessmentResult::query()->delete();

    expect(fn () => CourseRegistration::query()->whereKey($registration->id)->delete())->toThrow(QueryException::class);
});

it('freezes the policy into the batch, so a later version does not change it', function () {
    $setup = compileSchool();
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]]);
    $batch = compile($setup);

    expect($batch->policy_snapshot['version_id'])->toBe($setup['version']->id)
        ->and($batch->policy_snapshot['scale']['max_grade_point'])->toBe(500)
        ->and(ResultPolicyVersion::query()->find($setup['version']->id)->status)->toBe('active');
});

/**
 * A compiled batch for Ada's CSC201 this semester.
 */
function compiledBatch(array $setup): ResultCompilation
{
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]]);

    return compile($setup);
}

function lifecycle(): ResultBatchLifecycle
{
    return app(ResultBatchLifecycle::class);
}

it('moves results through submitted, approved and finalized, recording each step and who took it', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    $officer = User::factory()->create(['school_id' => $setup['school']->id, 'role' => UserRole::ExamOfficer, 'name' => 'Sam Officer']);

    lifecycle()->submit($batch, $officer);
    lifecycle()->approve($batch, $setup['admin']);

    expect(fn () => lifecycle()->submit($batch, $officer))->toThrow(DomainException::class, 'These results are approved, so they can\'t be submitted now.');

    lifecycle()->finalize($batch, $officer);
    $batch->refresh();

    expect($batch->only(['status', 'submitted_by', 'approved_by', 'finalized_by']))->toBe(['status' => 'finalized', 'submitted_by' => $officer->id, 'approved_by' => $setup['admin']->id, 'finalized_by' => $officer->id])
        ->and($batch->events()->pluck('event')->all())->toBe(['finalized', 'approved', 'submitted', 'compiled'])
        ->and($batch->events()->first()->data)->toBeNull();
});

it('does all three steps at once, noting the same person did them', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);

    expect(lifecycle()->samePersonWarning($batch, $setup['admin']))->toContain('You also compiled these results');

    lifecycle()->submitApproveAndFinalize($batch, $setup['admin']);

    expect($batch->fresh()->status)->toBe('finalized')
        ->and($batch->events()->take(3)->get()->map(fn ($event) => [$event->event, $event->data['same_person'] ?? false])->all())
        ->toBe([['finalized', true], ['approved', true], ['submitted', true]]);
});

it('lets only those the workflow settings allow finalize and reopen', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    $officer = User::factory()->create(['school_id' => $setup['school']->id, 'role' => UserRole::ExamOfficer]);
    app(UpdateSchoolResultSettings::class)->handle($setup['school']->id, [
        'finalize_roles' => [UserRole::Admin->value], 'reopen_roles' => [UserRole::Admin->value], 'warn_same_person' => false, 'allow_self_approved_fail_to_pass' => false,
    ], $setup['admin']);

    lifecycle()->submit($batch, $officer);
    lifecycle()->approve($batch, $officer);

    expect(fn () => lifecycle()->finalize($batch, $officer))->toThrow(DomainException::class, 'don\'t let you finalize')
        ->and(lifecycle()->samePersonWarning($batch, $officer))->toBeNull();

    lifecycle()->finalize($batch, $setup['admin']);

    expect(fn () => lifecycle()->reopen($batch, 'mark error', $officer))->toThrow(DomainException::class, 'don\'t let you reopen')
        ->and(fn () => lifecycle()->submit($batch, User::factory()->create(['role' => UserRole::Admin])))->toThrow(DomainException::class, 'Only the Admin or the Exam Officer of the school');
});

it('locks the students\' opening balances when their results are finalized', function () {
    $setup = compileSchool();
    $balance = OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['ada']->id, 'ctcr' => 20, 'ctce' => 20, 'ctgp' => '80', 'computed_cgpa' => '4.00']);
    $batch = compiledBatch($setup);

    lifecycle()->submit($batch, $setup['admin']);
    lifecycle()->approve($batch, $setup['admin']);

    expect($balance->fresh()->isLocked())->toBeFalse();

    lifecycle()->finalize($batch, $setup['admin']);

    expect($balance->fresh()->isLocked())->toBeTrue();
});

it('lets the scheme in force change until results or opening balances are worked out with it, confirmed again before compiling', function () {
    $setup = compileSchool();
    $scheme = $setup['version']->gradingScheme;
    $schemes = app(SaveGradingScheme::class);
    $fourPoint = $schemes->current($scheme);
    $fourPoint['max_grade_point'] = '4.00';
    $fourPoint['bands'] = array_map(fn (array $band): array => [...$band, 'grade_point' => min((float) $band['grade_point'], 4.0)], $fourPoint['bands']);
    $fourPoint['classification_bands'] = [];

    $scheme = $schemes->handle($setup['school']->id, $scheme, $fourPoint, confirm: false, user: $setup['admin']);

    expect(readiness($setup)['blocks'])->toContain("The grading scheme \"{$scheme->name}\" was changed and hasn't been confirmed again. Confirm it under Grading schemes.");

    $scheme = $schemes->handle($setup['school']->id, $scheme, $fourPoint, confirm: true, user: $setup['admin']);
    $batch = compiledBatch($setup);
    $fourPoint['bands'][0]['remark'] = 'Failed';

    expect($scheme->isLocked())->toBeTrue()
        ->and(fn () => $schemes->handle($setup['school']->id, $scheme, $fourPoint, confirm: true, user: $setup['admin']))->toThrow(DomainException::class, GradingScheme::LOCKED_MESSAGE);

    lifecycle()->discard($batch, 'Wrong scale', $setup['admin']);

    expect($scheme->isLocked())->toBeFalse();

    OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['bola']->id, 'ctcr' => 10, 'ctce' => 10, 'ctgp' => '30', 'computed_cgpa' => '3.00', 'result_policy_version_id' => $setup['version']->id]);

    expect($scheme->isLocked())->toBeTrue();
});

it('lets the promotion rules in force change until results are worked out with them, confirmed again before compiling', function () {
    $setup = compileSchool();
    $ruleSet = $setup['version']->promotionRuleSet;
    $ruleSets = app(SavePromotionRuleSet::class);
    $rules = $ruleSets->current($ruleSet);
    $rules['rules'][0]['min_cgpa'] = '1.50';

    $ruleSet = $ruleSets->handle($setup['school']->id, $ruleSet, $rules, confirm: false, user: $setup['admin']);

    expect(readiness($setup)['blocks'])->toContain("The promotion rules \"{$ruleSet->name}\" were changed and haven't been confirmed again. Confirm them under Promotion rule sets.");

    $ruleSet = $ruleSets->handle($setup['school']->id, $ruleSet, $rules, confirm: true, user: $setup['admin']);
    $batch = compiledBatch($setup);
    $rules['rules'][0]['min_cgpa'] = '1.00';

    expect($ruleSet->isLocked())->toBeTrue()
        ->and(fn () => $ruleSets->handle($setup['school']->id, $ruleSet, $rules, confirm: true, user: $setup['admin']))->toThrow(DomainException::class, PromotionRuleSet::LOCKED_MESSAGE);

    lifecycle()->discard($batch, 'Wrong rules', $setup['admin']);

    expect($ruleSet->isLocked())->toBeFalse();
});

it('refuses to delete a student with compiled results, saying why, until the results are discarded', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    $policy = new StudentPolicy;
    $response = $policy->delete($setup['admin'], $setup['ada']);

    expect($response->denied())->toBeTrue()
        ->and($response->message())->toBe(StudentPolicy::HAS_RESULTS_MESSAGE)
        ->and($response->message(2, 3))->toBe('2 of the selected students have compiled results, promotion decisions or score adjustments, so they were not deleted.')
        ->and($policy->delete($setup['admin'], $setup['bola'])->allowed())->toBeTrue();

    lifecycle()->discard($batch, 'Wrong student', $setup['admin']);

    expect($policy->delete($setup['admin'], $setup['ada'])->allowed())->toBeTrue();
});

it('discards results never finalized, keeping the batch\'s history, and compiles them again later', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);

    expect(fn () => lifecycle()->discard($batch, '', $setup['admin']))->toThrow(DomainException::class, 'Give a reason.');

    lifecycle()->discard($batch, 'Wrong marks uploaded', $setup['admin']);

    expect($batch->fresh()->status)->toBe('discarded')
        ->and(SemesterResult::count())->toBe(0)
        ->and($batch->events()->first()->only(['event', 'note']))->toBe(['event' => 'discarded', 'note' => 'Wrong marks uploaded']);

    compile($setup);

    expect($batch->fresh()->status)->toBe('compiled')->and(SemesterResult::count())->toBe(1);
});

it('never discards results that were finalized, even after a reopen', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    lifecycle()->submitApproveAndFinalize($batch, $setup['admin']);

    expect(fn () => lifecycle()->discard($batch, 'x', $setup['admin']))->toThrow(DomainException::class, 'were finalized before');

    lifecycle()->reopen($batch, 'A mark was wrong', $setup['admin']);
    compile($setup);

    expect($batch->fresh()->only(['status', 'reopened_by']))->toBe(['status' => 'compiled', 'reopened_by' => $setup['admin']->id])
        ->and(fn () => lifecycle()->discard($batch->fresh(), 'x', $setup['admin']))->toThrow(DomainException::class, 'were finalized before');
});

it('reopens results that later semesters build on, and restates those semesters when compiled again', function () {
    $setup = compileSchool();
    $old = register($setup['ada'], $setup['csc203'], $setup['previous']);
    assess($setup['csc203'], $setup['previous'], [$old->id => [20, 50]]); // 70: A (5)
    $previous = compile($setup, $setup['previous']);
    lifecycle()->submitApproveAndFinalize($previous, $setup['admin']);
    $current = compiledBatch($setup);                                       // CSC201 70: A
    lifecycle()->submitApproveAndFinalize($current, $setup['admin']);
    $later = SemesterResult::query()->where('academic_session_id', $setup['current']->id)->sole();

    expect([(float) $later->gpa, (float) $later->cgpa])->toBe([5.0, 5.0])
        ->and(lifecycle()->reopenPreview($previous))->toMatchArray(['later_results' => 1, 'students' => 1]);

    // the CSC203 exam mark was wrong: 50 should have been 20 (40: E, 1 point)
    lifecycle()->reopen($previous, 'Exam mark keyed wrongly', $setup['admin']);
    Assessment::query()->where('course_id', $setup['csc203']->id)->update(['status' => 'open']);
    AssessmentResult::query()->where('course_registration_id', $old->id)->where('score', 50)->firstOrFail()->update(['score' => 20]);
    Assessment::query()->where('course_id', $setup['csc203']->id)->update(['status' => 'finalized']);
    compile($setup, $setup['previous']);

    $later->refresh();
    $restatement = $later->restatements()->sole();

    // its own GPA stays; the cumulative figures follow: (2 x 1 + 3 x 5) / 5 = 3.40
    expect([(float) $later->gpa, (float) $later->cgpa])->toBe([5.0, 3.4])
        ->and($restatement->only(['cause', 'result_compilation_id', 'old_ctcr', 'new_ctcr']))->toBe(['cause' => 'recompiled', 'result_compilation_id' => $previous->id, 'old_ctcr' => 5, 'new_ctcr' => 5])
        ->and([(float) $restatement->old_cgpa, (float) $restatement->new_cgpa])->toBe([5.0, 3.4])
        ->and($current->fresh()->status)->toBe('finalized');
});

it('restates later semesters when an earlier one is compiled after them', function () {
    $setup = compileSchool();
    compiledBatch($setup); // this semester first: CGPA 5.00 from CSC201 alone
    $old = register($setup['ada'], $setup['csc203'], $setup['previous']);
    assess($setup['csc203'], $setup['previous'], [$old->id => [5, 5]]); // 10: F

    compile($setup, $setup['previous']);

    // (2 x 0 + 3 x 5) / 5
    expect((float) SemesterResult::query()->where('academic_session_id', $setup['current']->id)->value('cgpa'))->toBe(3.0);
});

it('restates compiled semesters when the opening balance changes', function () {
    $setup = compileSchool();
    $balance = OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['ada']->id, 'ctcr' => 20, 'ctce' => 20, 'ctgp' => '80', 'computed_cgpa' => '4.00']);
    compiledBatch($setup); // (80 + 15) / 23 = 4.13

    app(ManageOpeningBalance::class)->edit($balance, ['ctcr' => '20', 'ctce' => '20', 'ctgp' => '60'], 'Registry corrected CTGP', $setup['admin']);
    $result = SemesterResult::query()->sole();

    // (60 + 15) / 23 = 3.26
    expect((float) $result->cgpa)->toBe(3.26)
        ->and($result->restatements()->sole()->only(['cause', 'note']))->toBe(['cause' => 'opening_balance', 'note' => 'Edited: Registry corrected CTGP']);
});

it('updates compiled repeat keys and restates when courses become equivalent', function () {
    $setup = compileSchool();
    $other = Department::factory()->create(['school_id' => $setup['school']->id, 'programme_type' => 'degree']);
    $theirs = Course::factory()->create(['school_id' => $setup['school']->id, 'department_id' => $other->id, 'code' => 'GST101-X', 'credit_units' => 2, 'level_code' => '100L']);
    $ours = Course::factory()->create(['school_id' => $setup['school']->id, 'department_id' => $setup['csc']->id, 'code' => 'GST101', 'credit_units' => 2, 'level_code' => '100L']);
    $old = register($setup['ada'], $theirs, $setup['previous']);
    assess($theirs, $setup['previous'], [$old->id => [5, 10]]);    // F
    compile($setup, $setup['previous']);
    $retake = register($setup['ada'], $ours, $setup['current']);
    assess($ours, $setup['current'], [$retake->id => [20, 40]]);   // 60: B (4)
    compile($setup);

    expect(SemesterResult::query()->where('academic_session_id', $setup['current']->id)->value('ctcr'))->toBe(4);

    app(ManageCourseEquivalences::class)->create($setup['school']->id, 'Use of English', 'degree', [$ours->id, $theirs->id], 'Same course', $setup['admin']);
    $later = SemesterResult::query()->where('academic_session_id', $setup['current']->id)->sole();

    expect(CourseResult::query()->pluck('repeat_key')->unique()->values()->all())->toHaveCount(1)
        ->and([$later->ctcr, (float) $later->cgpa])->toBe([2, 4.0])
        ->and($later->restatements()->sole()->cause)->toBe('equivalence');
});

it('locks marks, assessments and course lists once results are compiled, until reopened or discarded', function () {
    $setup = compileSchool();
    $registration = register($setup['ada'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$registration->id => [20, 50]], finalize: false);
    $exam = Assessment::query()->where('title', 'Exam')->sole();
    Assessment::query()->update(['status' => 'finalized']);
    $batch = compile($setup);
    $submission = CourseRegistrationSubmission::forStudent($setup['ada'], $setup['current']);

    // an assessment added after compiling can't take this student's marks either
    $late = Assessment::factory()->create(['course_id' => $setup['csc201']->id, 'academic_session_id' => $setup['current']->id, 'title' => 'Bonus CA', 'max_score' => 5]);

    expect(fn () => AssessmentResult::record($late, $registration, 5))->toThrow(DomainException::class, ResultCompilation::LOCKED_MESSAGE)
        ->and(fn () => AssessmentResult::recordMany($late, [['registration' => $registration, 'score' => 5.0]]))->toThrow(DomainException::class, ResultCompilation::LOCKED_MESSAGE)
        ->and(fn () => $exam->fresh()->update(['status' => 'open']))->toThrow(DomainException::class, ResultCompilation::LOCKED_MESSAGE)
        ->and(fn () => $exam->fresh()->delete())->toThrow(DomainException::class, ResultCompilation::LOCKED_MESSAGE)
        ->and($submission->addApprovedElective($setup['csc205'], $setup['admin']))->toBeFalse()
        ->and($submission->allocateAndApproveEligibleCourses($setup['admin']))->toBe(0);

    lifecycle()->discard($batch, 'redo', $setup['admin']);

    // discarded: nothing locked any more
    $exam->fresh()->update(['status' => 'open']);

    expect(AssessmentResult::record($exam->fresh(), $registration, 60)->score)->toEqual(60)
        ->and($submission->addApprovedElective($setup['csc205'], $setup['admin']))->toBeTrue();
});

it('lifts the locks on a reopened batch only', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    $exam = Assessment::query()->where('title', 'Exam')->sole();
    lifecycle()->submitApproveAndFinalize($batch, $setup['admin']);

    expect($exam->hasLockedResults())->toBeTrue();

    lifecycle()->reopen($batch, 'check a mark', $setup['admin']);

    expect($exam->fresh()->hasLockedResults())->toBeFalse();
});

it('rebuilds a stored policy snapshot exactly', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);

    expect(PolicySnapshot::fromArray($batch->policy_snapshot)->hash())->toBe($batch->policy_hash);
});

it('marks unfinalized results out of date when a new policy version changes their rules, and refuses one that would change finalized results', function () {
    $setup = compileSchool();
    $batch = compiledBatch($setup);
    $version = app(DuplicateResultPolicyVersion::class)->handle($setup['version'], $setup['admin']);

    app(ActivateResultPolicyVersion::class)->handle($version, '2026/2027', $setup['admin']);
    $batch->refresh();

    expect($batch->is_stale)->toBeTrue()
        ->and($batch->events()->first()->event)->toBe('marked_stale')
        ->and(fn () => lifecycle()->submit($batch, $setup['admin']))->toThrow(DomainException::class, 'out of date');

    compile($setup);
    lifecycle()->submitApproveAndFinalize($batch->fresh(), $setup['admin']);
    $newer = app(DuplicateResultPolicyVersion::class)->handle($version, $setup['admin']);

    expect(fn () => app(ActivateResultPolicyVersion::class)->handle($newer, '2026/2027', $setup['admin']))
        ->toThrow(DomainException::class, 'Finalized results would change')
        ->and($newer->fresh()->status)->toBe('draft');

    // from a later year it touches nothing finalized
    app(ActivateResultPolicyVersion::class)->handle($newer, '2027/2028', $setup['admin']);

    expect($newer->fresh()->status)->toBe('active')->and($batch->fresh()->is_stale)->toBeFalse();
});

/**
 * Ada: last semester failed CSC203 (finalized); this semester CSC201 (A),
 * the CSC205 elective (F) and CSC203 retaken (B); Bola: CSC201 (C). Ada
 * brought in 20/20/80 with GST101 still failed.
 *
 * @return array{setup: array<string, mixed>, batch: ResultCompilation}
 */
function reportScenario(): array
{
    $setup = compileSchool();
    OpeningBalance::create(['school_id' => $setup['school']->id, 'student_id' => $setup['ada']->id, 'ctcr' => 22, 'ctce' => 20, 'ctgp' => '80', 'computed_cgpa' => '3.64'])
        ->failedCourses()->create(['school_id' => $setup['school']->id, 'course_code' => 'GST101', 'normalised_code' => 'GST101', 'credit_units' => 2, 'grade_point' => '0', 'match_status' => 'not_found']);

    $old = register($setup['ada'], $setup['csc203'], $setup['previous']);
    assess($setup['csc203'], $setup['previous'], [$old->id => [5, 20]]);
    lifecycle()->submitApproveAndFinalize(compile($setup, $setup['previous']), $setup['admin']);

    $s = $setup['current'];
    [$a1, $a2, $a3, $b1] = [register($setup['ada'], $setup['csc201'], $s), register($setup['ada'], $setup['csc205'], $s), register($setup['ada'], $setup['csc203'], $s), register($setup['bola'], $setup['csc201'], $s)];
    assess($setup['csc201'], $s, [$a1->id => [25, 50], $b1->id => [15, 40]]); // 75 A, 55 C
    assess($setup['csc205'], $s, [$a2->id => [5, 20]]);                       // 25 F
    assess($setup['csc203'], $s, [$a3->id => [20, 45]]);                      // 65 B

    return ['setup' => $setup, 'batch' => compile($setup)];
}

it('builds the broadsheet: a column per course, each student\'s grades, figures and outstanding courses', function () {
    ['setup' => $setup, 'batch' => $batch] = reportScenario();

    $sheet = app(BuildBroadsheet::class)->handle($batch);
    $ada = $sheet['rows']->firstWhere('matric', 'M/001');
    $bola = $sheet['rows']->firstWhere('matric', 'M/002');

    expect($sheet['courses']->pluck('code')->all())->toBe(['CSC201', 'CSC203', 'CSC205'])
        ->and($sheet['isFinal'])->toBeFalse()
        ->and($ada['grades']['CSC201'])->toBe(['score' => '75', 'grade' => 'A', 'pass' => true, 'carryover' => false])
        ->and($ada['grades']['CSC205']['pass'])->toBeFalse()
        // the retaken CSC203 is passed; the failed elective and the brought-in GST101 are still owed
        ->and($ada['outstanding'])->toBe(['GST101', 'CSC205'])
        ->and($bola['grades'])->toHaveKey('CSC201')->not->toHaveKey('CSC203')
        ->and($bola['outstanding'])->toBe([])
        ->and($sheet['summary'])->toMatchArray(['students' => 2, 'passedAll' => 1]);
});

it('produces the broadsheet as a PDF', function () {
    ['batch' => $batch] = reportScenario();

    expect(app(GenerateBroadsheet::class)->pdf($batch)->output())->toStartWith('%PDF');
});

it('produces the summary sheet as a PDF with only the semester and cumulative figures and the carry-overs', function () {
    ['batch' => $batch] = reportScenario();

    $data = app(GenerateBroadsheet::class)->summaryData($batch);
    $html = view('pdf.result-summary', $data)->render();
    $ada = $data['rows']->firstWhere('matric', 'M/001');

    expect(app(GenerateBroadsheet::class)->summaryPdf($batch)->output())->toStartWith('%PDF')
        ->and($data['title'])->toBe('Semester Result Summary')
        ->and($html)->toContain('<th>CTCR</th><th>CTCE</th><th>CTGP</th><th>CGPA</th>')
        ->toContain('Remark')
        ->toContain($ada['cgpa'])
        // the failed elective and the brought-in GST101; Bola passed everything
        ->toContain('RPT: GST101, CSC205')
        ->toContain('Pass')
        // no course columns
        ->not->toContain('CSC201<br>');
});

it('builds a student\'s cumulative record from the opening balance through every semester', function () {
    ['setup' => $setup] = reportScenario();

    $record = app(GenerateStudentRecord::class)->data($setup['ada']);

    expect($record['opening'])->toMatchArray(['ctcr' => 22, 'ctce' => 20, 'cgpa' => '3.64', 'outstanding' => ['GST101']])
        ->and(array_column($record['semesters'], 'session'))->toBe(['2025/2026 Second', '2026/2027 First'])
        ->and($record['semesters'][0]['final'])->toBeTrue()
        ->and($record['semesters'][1]['final'])->toBeFalse()
        ->and(array_column($record['semesters'][1]['courses'], 'grade'))->toEqualCanonicalizing(['A', 'B', 'F'])
        ->and($record['now']['outstanding'])->toBe(['GST101', 'CSC205'])
        ->and($record['now']['class'])->not->toBeNull()
        ->and(app(GenerateStudentRecord::class)->pdf($setup['ada'])->output())->toStartWith('%PDF');
});

it('reports every opening balance with both CGPAs and the courses not linked', function () {
    ['setup' => $setup] = reportScenario();
    OpeningBalance::query()->update(['issued_cgpa' => '3.70', 'cgpa_matches' => false]);

    $path = app(GenerateOpeningBalanceXlsx::class)->checkReport($setup['school']->id);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();
    @unlink($path);

    expect($rows[1][0])->toBe('M/001')
        ->and(array_slice($rows[1], 7, 3))->toBe([3.7, 3.64, 'Differs: review needed'])
        ->and($rows[1][12])->toBe('GST101: No course has this code')
        ->and($rows[1][13])->toBe('Yes'); // locked: last semester was finalized
});

function adjustments(): ManageScoreAdjustments
{
    return app(ManageScoreAdjustments::class);
}

/**
 * Ada failed CSC201 with 38 (CA 18 + exam 20) and Bola got 55; results
 * compiled. An Exam Officer and the policy's largest moderation of 5.
 *
 * @return array<string, mixed>
 */
function adjustmentScenario(string $maxModeration = '5'): array
{
    $setup = compileSchool();
    $setup['version']->update(['max_moderation_delta' => $maxModeration]);
    $a = register($setup['ada'], $setup['csc201'], $setup['current']);
    $b = register($setup['bola'], $setup['csc201'], $setup['current']);
    assess($setup['csc201'], $setup['current'], [$a->id => [18, 20], $b->id => [15, 40]]);

    return [
        ...$setup,
        'adaReg' => $a, 'bolaReg' => $b,
        'exam' => Assessment::query()->where('title', 'Exam')->sole(),
        'officer' => User::factory()->create(['school_id' => $setup['school']->id, 'role' => UserRole::ExamOfficer, 'name' => 'Sam Officer']),
        'batch' => compile($setup),
    ];
}

it('corrects a mark only once approved, even on a finalized assessment under compiled results, and makes the results out of date', function () {
    $s = adjustmentScenario();

    $request = adjustments()->requestCorrection($s['adaReg'], $s['exam'], '25', 'Exam script re-marked: 25, not 20', $s['officer']);
    $item = $request->items()->sole();

    // 18 + 25 = 43: E, a pass
    expect($request->only(['kind', 'status', 'crosses_pass_threshold']))->toBe(['kind' => 'correction', 'status' => 'pending', 'crosses_pass_threshold' => true])
        ->and([$item->original_score, $item->new_score, $item->original_grade, $item->new_grade])->toEqual(['20.00', '25.00', 'F', 'E'])
        ->and((float) AssessmentResult::query()->where('course_registration_id', $s['adaReg']->id)->where('assessment_id', $s['exam']->id)->value('score'))->toBe(20.0);

    adjustments()->approve($request, $s['admin'], 'Checked the script');

    $mark = AssessmentResult::query()->where('course_registration_id', $s['adaReg']->id)->where('assessment_id', $s['exam']->id)->sole();

    expect((float) $mark->score)->toBe(25.0)
        ->and($mark->changes()->latest('id')->first()->only(['source', 'score_adjustment_id']))->toBe(['source' => 'correction', 'score_adjustment_id' => $item->id])
        ->and($request->fresh()->only(['status', 'decided_by', 'self_approved']))->toBe(['status' => 'approved', 'decided_by' => $s['admin']->id, 'self_approved' => false])
        ->and($s['batch']->fresh()->is_stale)->toBeTrue();

    compile($s);

    expect(CourseResult::query()->where('course_registration_id', $s['adaReg']->id)->value('grade'))->toBe('E');
});

it('needs a second person to turn a fail into a pass, unless the school lets one person do it with a reason', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['adaReg'], $s['exam'], '25', 'Re-marked', $s['admin']);

    expect(adjustments()->needsSecondPerson($request, $s['admin']))->toBeTrue()
        ->and(fn () => adjustments()->approve($request, $s['admin']))->toThrow(DomainException::class, 'another person has to approve it');

    app(UpdateSchoolResultSettings::class)->handle($s['school']->id, [...SchoolResultSetting::DEFAULTS, 'allow_self_approved_fail_to_pass' => true], $s['admin']);

    expect(fn () => adjustments()->approve($request, $s['admin'], selfApprovalReason: 'Only Admin here'))->toThrow(DomainException::class, 'give a reason and confirm');

    adjustments()->approve($request, $s['admin'], selfApprovalReason: 'I am the only Admin', confirmed: true);

    expect($request->fresh()->only(['status', 'self_approved', 'self_approval_reason']))->toBe(['status' => 'approved', 'self_approved' => true, 'self_approval_reason' => 'I am the only Admin']);
});

it('lets the person who asked approve a change that doesn\'t turn a fail into a pass', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['bolaReg'], $s['exam'], '35', 'Addition error', $s['admin']); // 55 -> 50: still a pass

    adjustments()->approve($request, $s['admin']);

    expect($request->fresh()->status)->toBe('approved')->and($request->crosses_pass_threshold)->toBeFalse();
});

it('refuses to approve while the results it changes are finalized, and once the mark moved on', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['bolaReg'], $s['exam'], '35', 'Addition error', $s['officer']);
    lifecycle()->submitApproveAndFinalize($s['batch'], $s['admin']);

    expect(fn () => adjustments()->approve($request, $s['admin']))->toThrow(DomainException::class, 'are finalized')
        ->and($request->fresh()->status)->toBe('pending');

    lifecycle()->reopen($s['batch'], 'Correction to apply', $s['admin']);
    AssessmentResult::query()->where('course_registration_id', $s['bolaReg']->id)->where('assessment_id', $s['exam']->id)->update(['score' => 30]);

    expect(fn () => adjustments()->approve($request, $s['admin']))->toThrow(DomainException::class, 'mark has changed since this correction was asked for');
});

it('refuses corrections that are not real changes or not possible', function () {
    $s = adjustmentScenario();

    expect(fn () => adjustments()->requestCorrection($s['adaReg'], $s['exam'], '20', 'x', $s['officer']))->toThrow(DomainException::class, 'already the student\'s mark')
        ->and(fn () => adjustments()->requestCorrection($s['adaReg'], $s['exam'], '71', 'x', $s['officer']))->toThrow(DomainException::class, 'more than the assessment\'s maximum of 70.00')
        ->and(fn () => adjustments()->requestCorrection($s['adaReg'], $s['exam'], '25', ' ', $s['officer']))->toThrow(DomainException::class, 'Give a reason')
        ->and(fn () => adjustments()->requestCorrection($s['adaReg'], $s['exam'], '2.555', 'x', $s['officer']))->toThrow(DomainException::class, 'at most 2 decimals');
});

it('moderates course totals within the largest moderation, applied when compiled, never touching the marks', function () {
    $s = adjustmentScenario();

    $request = adjustments()->requestModeration($s['csc201'], $s['current'], '+3', [$s['adaReg']->id, $s['bolaReg']->id], 'Exam was too hard', $s['officer']);
    $items = $request->items()->get()->keyBy('student_id');

    // Ada 38 -> 41 (F -> E), Bola 55 -> 58
    expect($items[$s['ada']->id]->only(['original_grade', 'new_grade', 'crosses_pass_threshold']))->toBe(['original_grade' => 'F', 'new_grade' => 'E', 'crosses_pass_threshold' => true])
        ->and((float) $items[$s['bola']->id]->new_total)->toBe(58.0)
        ->and($request->crosses_pass_threshold)->toBeTrue();

    adjustments()->approve($request, $s['admin']);
    compile($s);
    $ada = CourseResult::query()->where('course_registration_id', $s['adaReg']->id)->sole();

    expect([(float) $ada->total_score, (float) $ada->moderation, $ada->grade])->toBe([41.0, 3.0, 'E'])
        ->and((float) AssessmentResult::query()->where('course_registration_id', $s['adaReg']->id)->sum('score'))->toBe(38.0)
        // 3 approved; 3 more would make 6, past the largest of 5
        ->and(fn () => adjustments()->requestModeration($s['csc201'], $s['current'], '3', [$s['adaReg']->id], 'again', $s['officer']))->toThrow(DomainException::class, 'goes past the largest moderation of 5.00');
});

it('adds marks to everyone failing the course, leaving out those already passing, but takes marks from everyone', function () {
    $s = adjustmentScenario('50');

    // Ada 38 (F) is moderated; Bola 55 (C) already passes and is left out
    $added = adjustments()->requestModeration($s['csc201'], $s['current'], '+3', null, 'Exam was too hard', $s['officer']);

    expect($added->items()->pluck('student_id')->all())->toBe([$s['ada']->id])
        ->and(adjustments()->previewModeration($s['csc201'], $s['current'], '+3', null)['items'])->toHaveCount(1);

    adjustments()->approve($added, $s['admin']);

    // with the 3 approved, Ada passes too (41, E), so there is no one left to add marks to
    expect(fn () => adjustments()->requestModeration($s['csc201'], $s['current'], '+1', null, 'again', $s['officer']))->toThrow(DomainException::class, 'already passes it')
        ->and(adjustments()->requestModeration($s['csc201'], $s['current'], '-2', null, 'Too generous', $s['officer'])->items()->count())->toBe(2);
});

it('lets the Admin ask for a moderation and approve it in one step, without the self-approval setting', function () {
    $s = adjustmentScenario();

    expect(fn () => adjustments()->moderateAndApprove($s['csc201'], $s['current'], '-1', null, 'x', $s['officer']))->toThrow(DomainException::class, 'Only the Admin');

    // Ada F -> E: the school doesn't allow self-approved fail -> pass, but the Admin's one step does it anyway
    $batch = adjustments()->moderateAndApprove($s['csc201'], $s['current'], '+3', null, 'Exam was too hard', $s['admin']);

    expect(SchoolResultSetting::forSchool($s['school']->id)->allow_self_approved_fail_to_pass)->toBeFalse()
        ->and($batch->only(['kind', 'status', 'crosses_pass_threshold', 'requested_by', 'decided_by', 'self_approved', 'self_approval_reason']))
        ->toBe(['kind' => 'moderation', 'status' => 'approved', 'crosses_pass_threshold' => true, 'requested_by' => $s['admin']->id, 'decided_by' => $s['admin']->id, 'self_approved' => true, 'self_approval_reason' => 'Exam was too hard']);
});

it('keeps nothing when the Admin\'s one-step moderation can\'t be approved', function () {
    $s = adjustmentScenario();
    lifecycle()->submitApproveAndFinalize($s['batch'], $s['admin']);

    expect(fn () => adjustments()->moderateAndApprove($s['csc201'], $s['current'], '+3', null, 'Exam was too hard', $s['admin']))->toThrow(DomainException::class, 'are finalized')
        ->and(ScoreAdjustmentBatch::count())->toBe(0);
});

it('refuses a moderation that would push a total past 0 or the course total, never clamping it', function () {
    $s = adjustmentScenario('50');

    expect(fn () => adjustments()->requestModeration($s['csc201'], $s['current'], '-40', null, 'x', $s['officer']))
        ->toThrow(DomainException::class, 'nothing is clamped: M/001: the course total would be -2.00, outside 0 to 100.00.')
        ->and(ScoreAdjustmentBatch::count())->toBe(0);

    adjustments()->requestModeration($s['csc201'], $s['current'], '-10', [$s['bolaReg']->id], 'Only Bola', $s['officer']);

    expect(ScoreAdjustment::query()->sole()->student_id)->toBe($s['bola']->id);
});

it('refuses moderation when the policy allows none', function () {
    $s = adjustmentScenario('0');

    expect(fn () => adjustments()->requestModeration($s['csc201'], $s['current'], '2', null, 'x', $s['officer']))->toThrow(DomainException::class, 'doesn\'t allow moderation');
});

it('rejects with a note, decides only once, and warns about adjustments waiting when compiling', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['bolaReg'], $s['exam'], '35', 'Addition error', $s['officer']);

    expect(readiness($s)['warnings'])->toContain('CSC201: a correction for 1 student(s) is waiting for a decision and is not included.')
        ->and(fn () => adjustments()->reject($request, '', $s['admin']))->toThrow(DomainException::class, 'Say why it is rejected.');

    adjustments()->reject($request, 'Script shows 40', $s['admin']);

    expect($request->fresh()->only(['status', 'decision_note']))->toBe(['status' => 'rejected', 'decision_note' => 'Script shows 40'])
        ->and(fn () => adjustments()->approve($request, $s['admin']))->toThrow(DomainException::class, 'already been rejected');
});

it('shows how far a failing total is from passing, without applying it', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['adaReg'], $s['exam'], '21', 'Re-added', $s['officer']); // 39: still F

    expect(adjustments()->gapToPass($request->items()->sole()))->toBe('1.00')
        ->and(adjustments()->gapToPass(adjustments()->requestCorrection($s['bolaReg'], $s['exam'], '41', 'x', $s['officer'])->items()->sole()))->toBeNull();
});

it('previews a correction without asking for it, with the same checks', function () {
    $s = adjustmentScenario();

    expect(adjustments()->previewCorrection($s['adaReg'], $s['exam'], '25'))->toEqual([
        'original_score' => '20.00', 'new_score' => '25.00', 'original_total' => '38.00', 'new_total' => '43.00',
        'original_grade' => 'F', 'new_grade' => 'E', 'crosses_pass_threshold' => true, 'gap_to_pass' => null,
    ])
        ->and(adjustments()->previewCorrection($s['adaReg'], $s['exam'], '21')['gap_to_pass'])->toBe('1.00')
        ->and(fn () => adjustments()->previewCorrection($s['adaReg'], $s['exam'], '71'))->toThrow(DomainException::class, 'more than the assessment\'s maximum')
        ->and(ScoreAdjustmentBatch::count())->toBe(0);
});

it('previews a moderation for each student, listing the students it can\'t be applied to instead of refusing', function () {
    $s = adjustmentScenario('50');

    $preview = adjustments()->previewModeration($s['csc201'], $s['current'], '-39', null);

    // Ada 38 - 39 = -1: not possible; Bola 55 -> 16
    expect($preview['largest'])->toBe('50.00')
        ->and($preview['items'])->toBe([[
            'student' => 'Student M/002 (M/002)', 'original_total' => '55.00', 'new_total' => '16.00',
            'original_grade' => 'C', 'new_grade' => 'F', 'crosses_pass_threshold' => false,
        ]])
        ->and($preview['problems'])->toBe(['M/001: the course total would be -1.00, outside 0 to 100.00.'])
        ->and(ScoreAdjustmentBatch::count())->toBe(0);
});

it('lets only the Admin and Exam Officer of the school ask for and decide adjustments', function () {
    $s = adjustmentScenario();
    $request = adjustments()->requestCorrection($s['bolaReg'], $s['exam'], '35', 'Addition error', $s['officer']);
    $elsewhere = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);

    expect($s['officer']->can('update', $request))->toBeTrue()
        ->and($s['admin']->can('view', $request))->toBeTrue()
        ->and($elsewhere->can('view', $request))->toBeFalse()
        ->and($elsewhere->can('update', $request))->toBeFalse();
});
