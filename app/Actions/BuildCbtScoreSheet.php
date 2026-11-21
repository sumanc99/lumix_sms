<?php

namespace App\Actions;

use App\Models\AssessmentResult;
use App\Models\CbtAttempt;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Level;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Gate;

/**
 * The data of a closed CBT's score sheet. Every score is the official result
 * the system recorded from a finalized attempt (scaled to the assessment's
 * maximum), read from the stored results - never recalculated or typed in.
 * Only students who actually took the CBT are listed.
 */
class BuildCbtScoreSheet
{
    /**
     * @return array<string, mixed>
     */
    public function handle(CbtTest $cbt, User $user): array
    {
        Gate::forUser($user)->authorize('downloadScores', $cbt);

        // after a merge its marks are in the kept assessment, among others
        $assessment = $cbt->assessment
            ?? $cbt->mergedIntoAssessment
            ?? throw new DomainException('This CBT has no results recorded.');

        $course = $cbt->course;
        $session = $cbt->academicSession;
        $school = $course->school;
        $levelName = Level::optionsForSchool($course->school_id)[$course->level_code] ?? ($course->level_code ?: '—');
        $type = $cbt->type === CbtTest::TYPE_EXAM ? 'Exam' : 'Test';
        $max = (float) $assessment->max_score;

        [$faculty, $department] = match ($course->scope) {
            Course::SCOPE_DEPARTMENT => [$course->faculty?->name ?? '—', $course->department->labelWithProgramme()],
            default => [$course->faculty?->name ?? '—', 'Faculty elective (shared)'],
        };

        $results = AssessmentResult::query()
            ->where('assessment_id', $assessment->id)
            ->when($cbt->isMerged(), fn ($query) => $query->whereIn('cbt_attempt_id', CbtAttempt::query()->select('id')->where('cbt_test_id', $cbt->id)))
            ->with(['student', 'cbtAttempt'])
            ->get()
            ->sortBy(fn (AssessmentResult $result): string => mb_strtolower($result->student->name))
            ->values();

        $rows = $results->map(fn (AssessmentResult $result, int $index): array => [
            'sn' => $index + 1,
            'matric' => $result->student->matric_number,
            'name' => $result->student->name,
            'course' => $course->code,
            'level' => $levelName,
            'cbt' => $cbt->title,
            'type' => $type,
            'score' => (float) $result->score,
            'max' => $max,
            'percent' => $max > 0 ? round((float) $result->score / $max * 100, 1) : 0.0,
            'submitted_at' => $result->cbtAttempt?->submitted_at,
            'auto' => $result->cbtAttempt?->status === 'auto_submitted',
        ]);

        $finalizedAttempts = CbtAttempt::query()->where('cbt_test_id', $cbt->id)->whereIn('status', ['submitted', 'auto_submitted'])->count();

        return [
            'schoolName' => $school->name,
            'logo' => $school->logoDataUri(),
            'faculty' => $faculty,
            'department' => $department,
            'cbtTitle' => $cbt->title,
            'type' => $type,
            'courseCode' => $course->code,
            'courseTitle' => $course->title,
            'level' => $levelName,
            'session' => $session->name,
            'semester' => $session->semester ? ucfirst($session->semester).' Semester' : '—',
            'maxScore' => $max,
            'rows' => $rows,
            'registered' => CourseRegistration::query()->where('course_id', $course->id)->where('academic_session_id', $session->id)->where('status', 'approved')->count(),
            'withoutResult' => max(0, $finalizedAttempts - $rows->count()),
            'reopened' => $cbt->reopen_count,
            'generatedOn' => now()->format('j F Y, H:i'),
            'generatedBy' => $user->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $sheet
     */
    public static function fileName(array $sheet, string $extension): string
    {
        return str("cbt-scores {$sheet['courseCode']} {$sheet['cbtTitle']}")->slug()->append('.'.$extension)->toString();
    }
}
