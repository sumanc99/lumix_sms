<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtTest;
use App\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Starts a student's attempt at a CBT, or returns the one they already have
 * (only one attempt per student per CBT is ever allowed). The server decides
 * eligibility and the deadline; nothing about either comes from the browser.
 */
class StartCbtAttempt
{
    public function handle(Student $student, CbtTest $cbt, ?string $ip = null, ?string $userAgent = null): CbtAttempt
    {
        try {
            return DB::transaction(fn (): CbtAttempt => $this->startOrResume($student, $cbt, $ip, $userAgent));
        } catch (UniqueConstraintViolationException) {
            // two requests raced to start it; the other one won, so use its attempt
            return CbtAttempt::query()->where('cbt_test_id', $cbt->id)->where('student_id', $student->id)->firstOrFail();
        }
    }

    protected function startOrResume(Student $student, CbtTest $cbt, ?string $ip, ?string $userAgent): CbtAttempt
    {
        $existing = CbtAttempt::query()->where('cbt_test_id', $cbt->id)->where('student_id', $student->id)->lockForUpdate()->first();

        if ($existing) {
            if (! $existing->isInProgress()) {
                throw new CbtAttemptException('already_submitted', 'You have already submitted this CBT.', 409);
            }

            return $existing;
        }

        $cbt = CbtTest::query()->lockForUpdate()->findOrFail($cbt->id);

        if (! CbtTest::query()->availableTo($student)->whereKey($cbt->id)->exists()) {
            throw new CbtAttemptException('not_eligible', 'This CBT is not available to you.', 403);
        }

        if ($cbt->starts_at !== null && $cbt->starts_at->isFuture()) {
            throw new CbtAttemptException('not_open_yet', 'This CBT has not opened yet.', 409, ['opens_at' => $cbt->starts_at->toIso8601String()]);
        }

        if ($cbt->ends_at !== null && ! $cbt->ends_at->isFuture()) {
            throw new CbtAttemptException('closed', 'This CBT is no longer open.', 409);
        }

        if ($cbt->questions()->doesntExist()) {
            throw new CbtAttemptException('no_questions', 'This CBT has no questions yet.', 409);
        }

        // the deadline: the duration from now, but never past the CBT's own closing time
        $expires = now()->addMinutes($cbt->duration_minutes);

        if ($cbt->ends_at !== null && $cbt->ends_at->lessThan($expires)) {
            $expires = $cbt->ends_at->copy();
        }

        $attempt = CbtAttempt::create([
            'cbt_test_id' => $cbt->id,
            'student_id' => $student->id,
            'started_at' => now(),
            'status' => 'in_progress',
            'expires_at' => $expires,
            'seed' => random_int(1, 2_000_000_000),
            'started_ip' => $ip,
            'started_user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ]);

        $attempt->recordEvent('started', false, ['expires_at' => $expires->toIso8601String(), 'duration_minutes' => $cbt->duration_minutes]);

        return $attempt;
    }
}
