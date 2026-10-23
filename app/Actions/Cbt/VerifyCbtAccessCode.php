<?php

namespace App\Actions\Cbt;

use App\Models\CbtAccessCode;
use App\Models\CbtAttempt;
use App\Models\CbtTest;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Checks the code a student enters before starting a CBT, against the one
 * an exam officer issued them for it. The code is bound to this student and
 * this CBT alone - looked up by (cbt_test_id, student_id), so entering the
 * right code for the wrong student (or vice versa) simply does not match.
 *
 * This runs before StartCbtAttempt and never touches attempt eligibility -
 * that stays entirely StartCbtAttempt's job, unchanged.
 */
class VerifyCbtAccessCode
{
    /**
     * @return CbtAccessCode the matched row, not yet marked activated - the
     *                       caller does that once the attempt itself exists
     */
    public function handle(Student $student, CbtTest $cbt, string $input): CbtAccessCode
    {
        // codes are generated from an uppercase-only alphabet, so case is never
        // meaningful - normalizing here means a pasted or oddly-cased entry
        // still matches, regardless of what the frontend happens to send
        $input = mb_strtoupper(trim($input));

        if ($input === '') {
            throw new CbtAttemptException('code_required', 'Enter the access code given to you by your Exam Officer.', 422);
        }

        // a wrong-code failure must survive even though the whole check ends
        // in a thrown exception, so the refusal is raised after the
        // transaction (which recorded it) has actually committed
        [$accessCode, $refusal] = DB::transaction(fn (): array => $this->check($student, $cbt, $input));

        if ($refusal !== null) {
            throw $refusal;
        }

        return $accessCode;
    }

    /**
     * @return array{0: ?CbtAccessCode, 1: ?CbtAttemptException}
     */
    protected function check(Student $student, CbtTest $cbt, string $input): array
    {
        $accessCode = CbtAccessCode::query()
            ->where('cbt_test_id', $cbt->id)
            ->where('student_id', $student->id)
            ->lockForUpdate()
            ->first();

        if ($accessCode === null) {
            return [null, new CbtAttemptException('code_not_issued', 'No access code has been issued to you for this CBT yet. Ask your Exam Officer.', 403)];
        }

        if ($accessCode->status === CbtAccessCode::REVOKED) {
            return [null, new CbtAttemptException('code_revoked', 'This access code has been revoked. Ask your Exam Officer for a new one.', 403)];
        }

        if ($accessCode->status === CbtAccessCode::ACTIVATED || $accessCode->status === CbtAccessCode::USED) {
            // a replayed/duplicate start request for the attempt this exact code already unlocked is harmless
            if ($accessCode->attempt_id !== null && $this->belongsToStudent($accessCode->attempt_id, $student)) {
                return [$accessCode, null];
            }

            return [null, new CbtAttemptException('code_already_used', 'This access code has already been used to start an attempt.', 409)];
        }

        if ($accessCode->expires_at !== null && $accessCode->expires_at->isPast()) {
            return [null, new CbtAttemptException('code_expired', 'This access code has expired. Ask your Exam Officer for a new one.', 403)];
        }

        if (! $accessCode->isCorrect($input)) {
            $accessCode->recordFailure();

            return [null, new CbtAttemptException(
                $accessCode->status === CbtAccessCode::REVOKED ? 'code_revoked' : 'code_incorrect',
                $accessCode->status === CbtAccessCode::REVOKED
                    ? 'Too many incorrect attempts. This code is now locked - ask your Exam Officer for a new one.'
                    : 'That access code is incorrect.',
                403,
            )];
        }

        return [$accessCode, null];
    }

    protected function belongsToStudent(int $attemptId, Student $student): bool
    {
        return CbtAttempt::query()->whereKey($attemptId)->where('student_id', $student->id)->exists();
    }
}
