<?php

use App\Models\AcademicSession;
use App\Models\Assessment;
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

/**
 * A CBT with two 2-mark MCQ questions and one 1-mark true/false question (5 marks),
 * in pending_review, plus a student with an approved registration.
 */
function cbtScenario(string $type = 'test', ?float $maxScore = null): array
{
    $school = School::factory()->create();
    $course = Course::factory()->create(['school_id' => $school->id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $lecturer = User::factory()->create(['school_id' => $school->id]);
    $officer = User::factory()->create(['school_id' => $school->id]);

    $cbt = CbtTest::factory()->create([
        'course_id' => $course->id, 'academic_session_id' => $session->id, 'created_by' => $lecturer->id,
        'title' => 'CBT Test 1', 'type' => $type, 'max_score' => $maxScore, 'status' => 'draft',
    ]);

    $questions = [];
    foreach ([['mcq', 2, ['A', 'B', 'C']], ['mcq', 2, ['X', 'Y']], ['true_false', 1, ['True', 'False']]] as $i => [$kind, $marks, $options]) {
        $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'type' => $kind, 'marks' => $marks, 'order' => $i]);
        foreach ($options as $n => $text) {
            CbtOption::factory()->create(['cbt_question_id' => $question->id, 'option_text' => $text, 'is_correct' => $n === 0, 'order' => $n]);
        }
        $questions[] = $question->load('options');
    }

    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $course->department_id]);
    $registration = CourseRegistration::factory()->approved()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id]);

    $live = function () use ($cbt, $officer): Assessment {
        $cbt->submitForReview();

        return $cbt->fresh()->approve($officer);
    };

    // answers a student's attempt: pick the correct (first) option on the first $correct questions, the wrong one otherwise
    $attempt = function (Student $for, int $correct) use ($cbt, $questions): CbtAttempt {
        $attempt = CbtAttempt::factory()->create(['cbt_test_id' => $cbt->id, 'student_id' => $for->id, 'status' => 'in_progress']);

        foreach ($questions as $i => $question) {
            CbtAnswer::create([
                'cbt_attempt_id' => $attempt->id, 'cbt_question_id' => $question->id,
                'cbt_option_id' => $question->options[$i < $correct ? 0 : 1]->id,
            ]);
        }

        return $attempt;
    };

    return compact('school', 'course', 'session', 'cbt', 'lecturer', 'officer', 'student', 'registration', 'live', 'attempt', 'questions');
}

it('only lets a well-formed CBT be reviewed, and only MCQ or true/false', function () {
    ['cbt' => $cbt, 'questions' => $questions] = cbtScenario();

    expect(fn () => CbtTest::factory()->create(['course_id' => $cbt->course_id, 'academic_session_id' => $cbt->academic_session_id])->submitForReview())
        ->toThrow(DomainException::class, 'Add at least one question.');

    $questions[0]->options()->update(['is_correct' => false]);
    expect(fn () => $cbt->submitForReview())->toThrow(DomainException::class, 'Question 1 needs exactly one correct option.');

    $questions[0]->options->first()->update(['is_correct' => true]);
    $questions[2]->update(['type' => 'essay']);
    expect(fn () => $cbt->submitForReview())->toThrow(DomainException::class, 'Question 3 must be multiple choice or true/false.');
});

it('goes live on approval and creates one assessment mirroring the CBT type and total marks', function () {
    ['cbt' => $cbt, 'live' => $live, 'officer' => $officer, 'course' => $course, 'session' => $session] = cbtScenario('exam');

    $assessment = $live();

    expect($cbt->fresh()->status)->toBe('live')->and($cbt->fresh()->validated_by)->toBe($officer->id)
        ->and($assessment->source)->toBe('cbt')->and($assessment->type)->toBe('exam')
        ->and((float) $assessment->max_score)->toBe(5.0)
        ->and($assessment->course_id)->toBe($course->id)->and($assessment->academic_session_id)->toBe($session->id)
        ->and($assessment->cbt_test_id)->toBe($cbt->id)
        ->and(fn () => $cbt->fresh()->approve($officer))->toThrow(DomainException::class);
});

it('can be returned to the lecturer with a note, and then only a draft is editable', function () {
    ['cbt' => $cbt, 'officer' => $officer] = cbtScenario();

    $cbt->submitForReview();
    expect($cbt->fresh()->isEditable())->toBeFalse();

    $cbt->fresh()->returnToLecturer($officer, 'Question 2 is unclear.');

    expect($cbt->fresh()->status)->toBe('draft')->and($cbt->fresh()->review_note)->toBe('Question 2 is unclear.')->and($cbt->fresh()->isEditable())->toBeTrue();
});

it('records the student\'s CBT result automatically when the attempt is finalized, without a lecturer', function () {
    ['live' => $live, 'attempt' => $attempt, 'student' => $student, 'registration' => $registration] = cbtScenario();
    $assessment = $live();

    $attempt = $attempt($student, 2); // 2 of 3 questions right = 4 of 5 marks
    expect(AssessmentResult::count())->toBe(0);

    $attempt->finalize();

    $result = AssessmentResult::sole();

    expect((float) $attempt->fresh()->score)->toBe(4.0)
        ->and((float) $result->score)->toBe(4.0)
        ->and($result->assessment_id)->toBe($assessment->id)
        ->and($result->cbt_attempt_id)->toBe($attempt->id)
        ->and($result->student_id)->toBe($student->id)
        ->and($result->course_registration_id)->toBe($registration->id)
        ->and($result->recorded_by)->toBeNull()
        ->and($result->assessment->source)->toBe('cbt')
        ->and($attempt->fresh()->result->id)->toBe($result->id);
});

it('never duplicates a result when the same attempt is processed again', function () {
    ['live' => $live, 'attempt' => $attempt, 'student' => $student] = cbtScenario();
    $live();
    $attempt = $attempt($student, 3);
    $attempt->finalize();

    $attempt->fresh()->save();
    $attempt->fresh()->update(['score' => $attempt->fresh()->score]);
    $attempt->fresh()->finalize();

    expect(AssessmentResult::count())->toBe(1)->and(AssessmentResult::sole()->changes)->toHaveCount(1);
});

it('scales the score to the maximum the CBT counts out of', function () {
    ['live' => $live, 'attempt' => $attempt, 'student' => $student] = cbtScenario('test', 20);
    $assessment = $live();
    $attempt($student, 2)->finalize(); // 4 of 5 marks, counting out of 20

    expect((float) $assessment->max_score)->toBe(20.0)->and((float) AssessmentResult::sole()->score)->toBe(16.0);
});

it('records nothing for a student who is not registered, or before the CBT is live', function () {
    ['live' => $live, 'attempt' => $attempt, 'course' => $course, 'session' => $session, 'cbt' => $cbt] = cbtScenario();

    $early = Student::factory()->create();
    $attempt($early, 3)->finalize(); // not live yet: no assessment
    $live();

    $unregistered = Student::factory()->create(['school_id' => $course->school_id, 'department_id' => $course->department_id]);
    CourseRegistration::factory()->create(['student_id' => $unregistered->id, 'course_id' => $course->id, 'academic_session_id' => $session->id, 'status' => 'pending']);
    $attempt($unregistered, 3)->finalize();

    expect(AssessmentResult::count())->toBe(0)
        ->and($cbt->fresh()->canBeTakenBy($unregistered))->toBeFalse();
});

it('closing the CBT submits unfinished attempts and finalizes the assessment', function () {
    ['live' => $live, 'attempt' => $attempt, 'student' => $student, 'cbt' => $cbt] = cbtScenario();
    $assessment = $live();
    $unfinished = $attempt($student, 1);

    $cbt->fresh()->close();

    expect($cbt->fresh()->status)->toBe('closed')
        ->and($unfinished->fresh()->status)->toBe('auto_submitted')
        ->and((float) $unfinished->fresh()->score)->toBe(2.0)
        ->and((float) AssessmentResult::sole()->score)->toBe(2.0)
        ->and($assessment->fresh()->isFinalized())->toBeTrue();

    // once finalized the result is official: a late save cannot change it
    $unfinished->fresh()->update(['score' => 5]);

    expect((float) AssessmentResult::sole()->score)->toBe(2.0);
});

it('lets only a registered student start a live CBT inside its window', function () {
    ['live' => $live, 'student' => $student, 'cbt' => $cbt] = cbtScenario();

    expect($cbt->canBeTakenBy($student))->toBeFalse(); // not live yet

    $live();

    expect($cbt->fresh()->canBeTakenBy($student))->toBeTrue()
        ->and($cbt->fresh()->canBeTakenBy(Student::factory()->create()))->toBeFalse();

    $cbt->fresh()->update(['ends_at' => now()->subMinute()]);
    expect($cbt->fresh()->canBeTakenBy($student))->toBeFalse();
});
