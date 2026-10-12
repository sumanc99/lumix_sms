<?php

namespace App\Actions;

use App\Models\CbtAttempt;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\CourseRegistration;
use App\Models\Level;
use Illuminate\Support\Str;

/**
 * The full, self-sufficient record of one CBT's examination: every question
 * and option, and every student's own selections, correctness and score -
 * built from the live cbt_questions/cbt_attempts/cbt_answers rows, which are
 * deleted once this report is safely on disk. Unlike BuildCbtScoreSheet (a
 * quick summary that stays valid after cleanup, since it reads the
 * permanent AssessmentResult rows), this is the one-time reconstruction of
 * "what happened" that has to be built before cleanup, because the rows it
 * reads will not exist afterwards.
 */
class BuildCbtExamReport
{
    private const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * @return array<string, mixed>
     */
    public function handle(CbtTest $cbt): array
    {
        $course = $cbt->course;
        $session = $cbt->academicSession;
        $school = $course->school;
        $levelName = Level::optionsForSchool($course->school_id)[$course->level_code] ?? ($course->level_code ?: '—');
        $type = $cbt->type === CbtTest::TYPE_EXAM ? 'Exam' : 'Test';
        $maxScore = $cbt->resultMaxScore();

        $questions = $cbt->questions()->with('options')->orderBy('order')->get();

        $optionLetters = []; // [question_id => [option_id => 'A', ...]]
        $correctOptionIds = []; // [question_id => option_id]

        $questionRows = $questions->values()->map(function (CbtQuestion $question, int $index) use (&$optionLetters, &$correctOptionIds): array {
            $letters = [];

            $options = $question->options->values()->map(function (CbtOption $option, int $optionIndex) use (&$letters): array {
                $letter = self::OPTION_LETTERS[$optionIndex] ?? (string) ($optionIndex + 1);
                $letters[$option->id] = $letter;

                return ['letter' => $letter, 'text' => $option->option_text, 'correct' => (bool) $option->is_correct];
            });

            $optionLetters[$question->id] = $letters;
            $correctOptionIds[$question->id] = $question->options->firstWhere('is_correct', true)?->id;

            return [
                'number' => $index + 1,
                'text' => $question->question_text,
                'type' => $question->type === 'true_false' ? 'True / False' : 'Multiple choice',
                'marks' => $question->marks,
                'options' => $options->all(),
            ];
        });

        $attempts = CbtAttempt::query()
            ->where('cbt_test_id', $cbt->id)
            ->with(['student', 'answers'])
            ->get()
            ->sortBy(fn (CbtAttempt $attempt): string => mb_strtolower($attempt->student->name))
            ->values();

        $students = $attempts->map(function (CbtAttempt $attempt) use ($questions, $optionLetters, $correctOptionIds, $maxScore): array {
            $answersByQuestion = $attempt->answers->keyBy('cbt_question_id');

            $answers = $questions->values()->map(function (CbtQuestion $question, int $index) use ($answersByQuestion, $optionLetters, $correctOptionIds): array {
                $answer = $answersByQuestion->get($question->id);

                return [
                    'number' => $index + 1,
                    'selected' => $answer?->cbt_option_id !== null ? ($optionLetters[$question->id][$answer->cbt_option_id] ?? '—') : null,
                    'correct' => $answer?->cbt_option_id !== null && $answer->cbt_option_id === $correctOptionIds[$question->id],
                    'marksAwarded' => (float) ($answer?->marks_awarded ?? 0),
                ];
            });

            $rawScore = (float) ($attempt->score ?? 0);
            $scaled = $maxScore > 0 && $attempt->cbtTest->totalMarks() > 0 ? round($rawScore / $attempt->cbtTest->totalMarks() * $maxScore, 2) : $rawScore;

            return [
                'matric' => $attempt->student->matric_number,
                'name' => $attempt->student->name,
                'answers' => $answers->all(),
                'rawScore' => $rawScore,
                'score' => $scaled,
                'percent' => $maxScore > 0 ? round($scaled / $maxScore * 100, 1) : 0.0,
                'submittedAt' => $attempt->submitted_at,
                'finalizedReason' => $attempt->finalized_reason,
                'attemptNumber' => $attempt->attempt_number,
                'violationCount' => $attempt->violation_count,
            ];
        });

        $finalizedCount = $attempts->whereIn('status', ['submitted', 'auto_submitted'])->count();
        $resultCount = $cbt->assessment?->results()->count() ?? 0;

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'cbtTitle' => $cbt->title,
            'type' => $type,
            'courseCode' => $course->code,
            'courseTitle' => $course->title,
            'level' => $levelName,
            'session' => $session->name,
            'semester' => $session->semester ? ucfirst($session->semester).' Semester' : '—',
            'closedAt' => now()->format('j F Y, H:i'),
            'maxScore' => $maxScore,
            'questions' => $questionRows->all(),
            'students' => $students->all(),
            'registered' => CourseRegistration::query()->where('course_id', $course->id)->where('academic_session_id', $session->id)->where('status', 'approved')->count(),
            'attempted' => $attempts->count(),
            'withoutResult' => max(0, $finalizedCount - $resultCount),
            'reopened' => $cbt->reopen_count,
            'generatedOn' => now()->format('j F Y, H:i'),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public static function fileName(array $report): string
    {
        return Str::slug("cbt-exam-report {$report['courseCode']} {$report['cbtTitle']}").'.pdf';
    }
}
