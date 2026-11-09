<?php

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function assessmentScenario(): array
{
    $school = School::factory()->create();
    $course = Course::factory()->create(['school_id' => $school->id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $assessment = Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']);
    $registration = CourseRegistration::factory()->approved()->create([
        'student_id' => Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id])->id,
        'course_id' => $course->id, 'academic_session_id' => $session->id,
    ]);

    return compact('school', 'course', 'session', 'assessment', 'registration');
}

it('defines a manually-recorded test by default and a CBT assessment from its CBT', function () {
    ['course' => $course, 'session' => $session, 'assessment' => $assessment] = assessmentScenario();

    expect($assessment->type)->toBe('test')->and($assessment->source)->toBe('manual')->and($assessment->cbt_test_id)->toBeNull();

    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'type' => 'exam']);
    $cbtAssessment = Assessment::create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CBT Exam', 'max_score' => 60, 'cbt_test_id' => $cbt->id, 'type' => 'test']);

    // the CBT decides the type and source, whatever was asked for
    expect($cbtAssessment->source)->toBe('cbt')->and($cbtAssessment->type)->toBe('exam')
        ->and($cbt->fresh()->assessment->id)->toBe($cbtAssessment->id);
});

it('keeps an assessment in the same school as its course and session, and unique per offering', function () {
    ['course' => $course, 'session' => $session] = assessmentScenario();
    $otherSchoolSession = AcademicSession::factory()->create();

    expect(fn () => Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $otherSchoolSession->id]))->toThrow(QueryException::class)
        ->and(fn () => Assessment::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'CA 1']))->toThrow(QueryException::class);

    $cbt = CbtTest::factory()->create();
    expect(fn () => Assessment::create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'title' => 'Wrong CBT', 'max_score' => 10, 'cbt_test_id' => $cbt->id]))
        ->toThrow(QueryException::class); // that CBT belongs to another course and session
});

it('records one mark per student per assessment and keeps a history of changes', function () {
    ['assessment' => $assessment, 'registration' => $registration] = assessmentScenario();

    $first = AssessmentResult::record($assessment, $registration, 14.5);
    $same = AssessmentResult::record($assessment, $registration, 14.5);
    $changed = AssessmentResult::record($assessment, $registration, 16.0);

    expect(AssessmentResult::count())->toBe(1)
        ->and($same->id)->toBe($first->id)->and($changed->id)->toBe($first->id)
        ->and((float) $changed->fresh()->score)->toBe(16.0)
        ->and($first->changes()->orderBy('id')->get()->map(fn ($c) => [$c->old_score === null ? null : (float) $c->old_score, (float) $c->new_score])->all())
        ->toBe([[null, 14.5], [14.5, 16.0]])
        ->and($first->fresh()->student_id)->toBe($registration->student_id)
        ->and($first->fresh()->course_id)->toBe($assessment->course_id);
});

it('refuses a mark for a student without an approved registration for that course and session', function () {
    ['assessment' => $assessment, 'registration' => $registration, 'course' => $course, 'session' => $session] = assessmentScenario();

    $pending = CourseRegistration::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'status' => 'pending']);
    $otherCourse = CourseRegistration::factory()->approved()->create(['academic_session_id' => $session->id]);

    expect(fn () => AssessmentResult::record($assessment, $pending, 10))->toThrow(DomainException::class)
        ->and(fn () => AssessmentResult::record($assessment, $otherCourse, 10))->toThrow(DomainException::class)
        ->and(AssessmentResult::count())->toBe(0);
});

it('refuses a mark above the assessment\'s maximum or below 0, however it is recorded', function () {
    ['assessment' => $assessment, 'registration' => $registration] = assessmentScenario(); // out of 20

    expect(fn () => AssessmentResult::record($assessment, $registration, 20.5))->toThrow(DomainException::class, 'must be between 0 and 20.00 (got 20.50)')
        ->and(fn () => AssessmentResult::record($assessment, $registration, -1.0))->toThrow(DomainException::class, 'must be between 0 and 20.00')
        ->and(fn () => AssessmentResult::recordMany($assessment, [['registration' => $registration, 'score' => 25.0]]))->toThrow(DomainException::class, 'must be between 0 and 20.00')
        ->and(AssessmentResult::count())->toBe(0);

    // the maximum itself and an absence are fine
    expect((float) AssessmentResult::record($assessment, $registration, 20.0)->score)->toBe(20.0)
        ->and(AssessmentResult::record($assessment, $registration, null)->status)->toBe(AssessmentResult::ABSENT);
});

it('refuses to record or change marks once the assessment is finalized, even through a stale copy', function () {
    ['assessment' => $assessment, 'registration' => $registration] = assessmentScenario();
    AssessmentResult::record($assessment, $registration, 12.0);

    // finalized elsewhere; $assessment still says open
    Assessment::query()->whereKey($assessment->id)->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);

    expect(fn () => AssessmentResult::record($assessment, $registration, 18.0))->toThrow(DomainException::class, AssessmentResult::FINALIZED_MESSAGE)
        ->and(fn () => AssessmentResult::recordMany($assessment, [['registration' => $registration, 'score' => 18.0]]))->toThrow(DomainException::class, AssessmentResult::FINALIZED_MESSAGE)
        ->and((float) AssessmentResult::query()->sole()->score)->toBe(12.0)
        ->and(AssessmentResult::query()->sole()->changes()->count())->toBe(1);

    // reopening lets marks change again
    $assessment->refresh()->update(['status' => Assessment::STATUS_OPEN, 'finalized_at' => null]);

    expect(AssessmentResult::recordMany($assessment, [['registration' => $registration, 'score' => 18.0]]))->toBe(1);
});

it('cannot attach a mark to another student, course or session even bypassing the model', function () {
    ['assessment' => $assessment, 'registration' => $registration] = assessmentScenario();
    $other = Student::factory()->create();

    $row = fn (array $override) => DB::table('assessment_results')->insert($override + [
        'assessment_id' => $assessment->id, 'course_registration_id' => $registration->id, 'student_id' => $registration->student_id,
        'course_id' => $assessment->course_id, 'academic_session_id' => $assessment->academic_session_id,
        'score' => 10, 'status' => 'recorded', 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(fn () => $row(['student_id' => $other->id]))->toThrow(QueryException::class)                       // someone else's registration
        ->and(fn () => $row(['academic_session_id' => AcademicSession::factory()->create()->id]))->toThrow(QueryException::class) // wrong session
        ->and(fn () => $row(['course_id' => Course::factory()->create()->id]))->toThrow(QueryException::class);                   // wrong course

    $row([]);

    expect(fn () => $row([]))->toThrow(QueryException::class); // a second mark for the same student and assessment
});

it('removes marks and their history with the assessment', function () {
    ['assessment' => $assessment, 'registration' => $registration] = assessmentScenario();
    AssessmentResult::record($assessment, $registration, 12);

    $assessment->delete();

    expect(AssessmentResult::count())->toBe(0)->and(DB::table('assessment_result_changes')->count())->toBe(0);
});
