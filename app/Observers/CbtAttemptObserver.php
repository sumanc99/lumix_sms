<?php

namespace App\Observers;

use App\Models\AssessmentResult;
use App\Models\CbtAttempt;
use App\Models\CourseRegistration;
use Illuminate\Support\Facades\Log;

/**
 * Turns a finalized CBT attempt into the student's official result. Nobody
 * copies anything by hand: as soon as an attempt is submitted (or auto-
 * submitted) with a score, the mark is recorded against the student's approved
 * registration for the CBT's course and session. Running it again for the
 * same attempt changes nothing, so there are never duplicate results.
 */
class CbtAttemptObserver
{
    public function saved(CbtAttempt $attempt): void
    {
        if (! $attempt->isFinalized() || $attempt->score === null) {
            return;
        }

        $cbt = $attempt->cbtTest;
        $assessment = $cbt->assessment;

        // only a CBT that went through review and became live has an assessment
        if (! $assessment || $assessment->isFinalized()) {
            return;
        }

        $registration = CourseRegistration::query()
            ->where('student_id', $attempt->student_id)
            ->where('course_id', $cbt->course_id)
            ->where('academic_session_id', $cbt->academic_session_id)
            ->where('status', 'approved')
            ->first();

        if (! $registration) {
            Log::warning('CBT attempt has no approved registration, so no result was recorded.', [
                'cbt_attempt_id' => $attempt->id, 'student_id' => $attempt->student_id, 'cbt_test_id' => $cbt->id,
            ]);

            return;
        }

        AssessmentResult::record($assessment, $registration, $cbt->scaledScore((float) $attempt->score), null, null, $attempt);
    }
}
