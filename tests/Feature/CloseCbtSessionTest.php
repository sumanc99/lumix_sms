<?php

use App\Actions\BuildCbtExamReport;
use App\Actions\Cbt\CloseCbtSession;
use App\Actions\GenerateCbtExamReportPdf;
use App\Models\AcademicSession;
use App\Models\AssessmentResult;
use App\Models\CbtAnswer;
use App\Models\CbtAttempt;
use App\Models\CbtAttemptEvent;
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
use Illuminate\Support\Facades\Storage;

/**
 * A live CBT with two registered students, one of whom takes it, closed via
 * CloseCbtSession rather than CbtTest::close() directly - the full
 * finalize -> report -> cleanup pipeline.
 */
function closeSessionScenario(): array
{
    Storage::fake('local');

    $school = School::factory()->create(['name' => 'Northbridge College']);
    LevelSeeder::seedSchool($school);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $course = Course::factory()->create(['school_id' => $school->id, 'level_code' => '200L', 'code' => 'CSC201']);
    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);

    $cbt = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'created_by' => $officer->id,
        'title' => 'Closure CBT', 'type' => 'test', 'max_score' => 10, 'status' => 'draft',
    ]);

    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => 'mcq', 'marks' => 10, 'order' => 0]);
    $correct = CbtOption::factory()->create(['cbt_question_id' => $question->id, 'option_text' => 'Right', 'is_correct' => true, 'order' => 0]);
    CbtOption::factory()->create(['cbt_question_id' => $question->id, 'option_text' => 'Wrong', 'is_correct' => false, 'order' => 1]);

    $register = fn (string $name, string $matric) => CourseRegistration::factory()->approved()->create([
        'student_id' => Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id, 'level' => '200L', 'name' => $name, 'matric_number' => $matric])->id,
        'course_id' => $course->id, 'academic_session_id' => $session->id,
    ]);

    $ada = $register('Ada Obi', 'CSC/1/001');
    $bola = $register('Bola Ige', 'CSC/1/002');

    $cbt->publish($officer);

    $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $cbt->id, 'student_id' => $ada->student_id, 'status' => 'in_progress']);
    CbtAnswer::create(['cbt_attempt_id' => $attempt->id, 'cbt_question_id' => $question->id, 'cbt_option_id' => $correct->id]);
    $attempt->recordEvent('started');
    $attempt->finalize();

    return compact('school', 'session', 'course', 'officer', 'ada', 'bola', 'attempt', 'question') + ['cbt' => $cbt->fresh()];
}

it('finalizes, generates a verified report, and deletes temporary data - keeping every permanent record', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'attempt' => $attempt, 'ada' => $ada] = closeSessionScenario();

    app(CloseCbtSession::class)->handle($cbt, $officer);

    $fresh = $cbt->fresh();
    expect($fresh->status)->toBe('closed')
        ->and($fresh->report_path)->not->toBeNull()
        ->and($fresh->report_generated_at)->not->toBeNull()
        ->and($fresh->data_purged_at)->not->toBeNull()
        ->and($fresh->isDataPurged())->toBeTrue();

    Storage::disk('local')->assertExists($fresh->report_path);
    expect(Storage::disk('local')->size($fresh->report_path))->toBeGreaterThan(0);

    // temporary data is gone
    expect(CbtAttempt::where('cbt_test_id', $cbt->id)->count())->toBe(0)
        ->and(CbtQuestion::where('cbt_test_id', $cbt->id)->count())->toBe(0)
        ->and(CbtOption::whereHas('question', fn ($q) => $q->where('cbt_test_id', $cbt->id))->count())->toBe(0)
        ->and(CbtAnswer::where('cbt_attempt_id', $attempt->id)->count())->toBe(0)
        ->and(CbtAttemptEvent::where('cbt_attempt_id', $attempt->id)->count())->toBe(0);

    // permanent data survives, untouched
    $result = AssessmentResult::where('student_id', $ada->student_id)->first();
    expect($result)->not->toBeNull()
        ->and((float) $result->score)->toBe(10.0)
        ->and($result->cbt_attempt_id)->toBeNull() // back-reference nulled, score itself intact
        ->and(CourseRegistration::whereKey($ada->id)->exists())->toBeTrue()
        ->and($fresh->events()->count())->toBeGreaterThan(0);
});

it('leaves scores finalized and temporary data intact if report generation fails', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closeSessionScenario();

    // simulate a failure during the report step (e.g. a disk/render fault)
    app()->bind(GenerateCbtExamReportPdf::class, fn () => new class
    {
        public function handle(array $report): never
        {
            throw new RuntimeException('disk unavailable');
        }
    });

    expect(fn () => app(CloseCbtSession::class)->handle($cbt, $officer))
        ->toThrow(DomainException::class, 'results are safely finalized');

    $fresh = $cbt->fresh();
    expect($fresh->status)->toBe('closed')              // finalization already committed
        ->and($fresh->report_path)->toBeNull()
        ->and($fresh->data_purged_at)->toBeNull()
        ->and($fresh->assessment->fresh()->isFinalized())->toBeTrue()
        ->and(CbtQuestion::where('cbt_test_id', $cbt->id)->count())->toBeGreaterThan(0); // nothing deleted
});

it('retries cleanly: calling it again after a closed-but-not-purged CBT only does the report+cleanup half', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closeSessionScenario();

    $cbt->close($officer); // simulate "closed, but the cleanup step never ran yet"
    expect($cbt->fresh()->report_path)->toBeNull();

    app(CloseCbtSession::class)->handle($cbt->fresh(), $officer);

    $fresh = $cbt->fresh();
    expect($fresh->report_path)->not->toBeNull()->and($fresh->isDataPurged())->toBeTrue();

    // calling it yet again (fully purged) is a safe no-op
    app(CloseCbtSession::class)->handle($fresh, $officer);
    expect($fresh->fresh()->report_path)->toBe($fresh->report_path);
});

it('refuses to close anything that is not live', function () {
    $draft = CbtTest::factory()->create(['status' => 'draft']);

    expect(fn () => app(CloseCbtSession::class)->handle($draft, User::factory()->create()))
        ->toThrow(DomainException::class, 'Only a live CBT');
});

it('saves a real PDF to disk as the closure report, before any data is deleted', function () {
    ['cbt' => $cbt, 'officer' => $officer] = closeSessionScenario();

    app(CloseCbtSession::class)->handle($cbt, $officer);

    $path = $cbt->fresh()->report_path;

    expect($path)->toContain('cbt-reports/')
        ->and(Storage::disk('local')->get($path))->toStartWith('%PDF');
});

it('includes every question and each student\'s own answers in the report, built before cleanup', function () {
    ['cbt' => $cbt, 'officer' => $officer, 'ada' => $ada] = closeSessionScenario();

    // captured independently, before CloseCbtSession deletes the source rows
    $report = app(BuildCbtExamReport::class)->handle($cbt->fresh());

    expect($report['questions'])->toHaveCount(1)
        ->and($report['students'])->toHaveCount(1)
        ->and($report['students'][0]['matric'])->toBe('CSC/1/001')
        ->and($report['students'][0]['answers'][0]['selected'])->toBe('A')
        ->and($report['students'][0]['answers'][0]['correct'])->toBeTrue()
        ->and($report['students'][0]['score'])->toBe(10.0);

    $pdf = app(GenerateCbtExamReportPdf::class)->handle($report);
    expect($pdf->output())->toStartWith('%PDF');
});
