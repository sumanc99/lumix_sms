<?php

namespace App\Http\Controllers\Student;

use App\Actions\Cbt\CbtAttemptException;
use App\Actions\Cbt\FinalizeExpiredCbtAttempts;
use App\Actions\Cbt\StartCbtAttempt;
use App\Actions\Cbt\VerifyCbtAccessCode;
use App\Http\Controllers\Controller;
use App\Models\CbtAccessCode;
use App\Models\CbtAttempt;
use App\Models\CbtTest;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a student sees before taking a CBT: the CBTs they may take (or have
 * taken), the instructions, and starting. A student only ever reaches CBTs of
 * their own school that they are registered for, or ones they have an attempt
 * on; anything else is a 404.
 */
class CbtController extends Controller
{
    public function index(Request $request, FinalizeExpiredCbtAttempts $expiry): Response
    {
        $student = $this->student($request);

        $cbts = CbtTest::query()->availableTo($student)->with('course')->get()
            ->merge(CbtTest::query()->whereHas('attempts', fn ($attempts) => $attempts->where('student_id', $student->id))->with('course')->get())
            ->unique('id')
            ->sortByDesc('id')
            ->values();

        $attempts = $student->cbtAttempts()->whereIn('cbt_test_id', $cbts->pluck('id'))->with('accessCode')->get()->each(fn (CbtAttempt $attempt) => $expiry->one($attempt))->keyBy('cbt_test_id');

        return Inertia::render('student/cbt/index', [
            'cbts' => $cbts->map(fn (CbtTest $cbt): array => $this->card($cbt, $attempts->get($cbt->id)))
                // a closed CBT the student never attempted is nothing to them now, and
                // a submitted one no longer needs their attention
                ->reject(fn (array $card): bool => $card['status'] === 'submitted' || ($card['status'] === 'ended' && $card['attempt_id'] === null))
                ->values()
                ->all(),
        ]);
    }

    /**
     * A self-contained walkthrough of the taking screen - fixed sample
     * questions, no real attempt, no server round-trips - so a student can
     * see how answering, flagging, navigating and submitting feels before
     * ever starting a real test or exam.
     */
    public function demo(): Response
    {
        return Inertia::render('student/cbt/demo');
    }

    public function show(Request $request, FinalizeExpiredCbtAttempts $expiry, int $cbt): Response
    {
        $student = $this->student($request);
        $test = $this->visibleCbt($student, $cbt);
        $attempt = $student->cbtAttempts()->where('cbt_test_id', $test->id)->with('accessCode')->first();

        if ($attempt) {
            $expiry->one($attempt);
        }

        return Inertia::render('student/cbt/show', [
            'cbt' => $this->card($test, $attempt) + [
                'question_count' => $test->questions()->count(),
                'total_marks' => $test->totalMarks(),
                'violation_limit' => $test->effectiveViolationLimit(),
                'sync_grace_seconds' => $test->sync_grace_seconds,
            ],
            'attempt_id' => $attempt?->id,
        ]);
    }

    public function start(Request $request, StartCbtAttempt $start, VerifyCbtAccessCode $verifyCode, int $cbt): RedirectResponse
    {
        $student = $this->student($request);
        $test = $this->visibleCbt($student, $cbt);
        // normalized once here so verify and activate check the exact same
        // value - codes are generated from an uppercase-only alphabet, so
        // case is never meaningful
        $code = mb_strtoupper(trim((string) $request->input('code', '')));

        try {
            $accessCode = $verifyCode->handle($student, $test, $code);
            $attempt = $start->handle($student, $test, $request->ip(), $request->userAgent());

            // re-checked independently of the verify step above, since the code
            // can be rotated (e.g. by a retake) in the gap between the two
            if (! $accessCode->activate($attempt, $request->ip(), $request->userAgent(), $code)) {
                throw new CbtAttemptException('code_already_used', 'This access code is no longer valid. Ask your Exam Officer for a new one.', 409);
            }
        } catch (CbtAttemptException $exception) {
            return back()->withErrors(['cbt' => $exception->getMessage()]);
        }

        return redirect()->route('student.cbt.attempts.take', $attempt->id);
    }

    protected function student(Request $request): Student
    {
        return $request->user('student');
    }

    /**
     * A CBT the student may see: one they are registered for and that is live,
     * or one they already have an attempt on.
     */
    protected function visibleCbt(Student $student, int $id): CbtTest
    {
        return CbtTest::query()
            ->whereKey($id)
            ->where(fn ($query) => $query
                ->whereIn('id', CbtTest::query()->availableTo($student)->select('cbt_tests.id'))
                ->orWhereHas('attempts', fn ($attempts) => $attempts->where('student_id', $student->id)))
            ->with('course')
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    protected function card(CbtTest $cbt, ?CbtAttempt $attempt): array
    {
        $status = match (true) {
            $attempt?->isInProgress() === true => 'in_progress',
            $attempt !== null => 'submitted',
            $cbt->status !== CbtTest::LIVE => 'ended',
            $cbt->starts_at?->isFuture() === true => 'upcoming',
            $cbt->ends_at !== null && ! $cbt->ends_at->isFuture() => 'ended',
            default => 'available',
        };

        // in_progress after a retake reset their access code back to "issued" -
        // they need a new one from the officer before they can resume. An
        // attempt with no access code at all never needed one in the first
        // place, so it keeps resuming freely.
        $needsCode = $status === 'in_progress'
            && $attempt->accessCode?->status === CbtAccessCode::ISSUED;

        return [
            'id' => $cbt->id,
            'title' => $cbt->title,
            'type' => $cbt->type,
            'course_code' => $cbt->course->code,
            'course_title' => $cbt->course->title,
            'duration_minutes' => $cbt->duration_minutes,
            'opens_at' => $cbt->starts_at?->toIso8601String(),
            'closes_at' => $cbt->ends_at?->toIso8601String(),
            'status' => $status,
            'submitted_at' => $attempt?->submitted_at?->toIso8601String(),
            'attempt_id' => $attempt?->id,
            'needs_code' => $needsCode,
            'can_start' => in_array($status, ['available', 'in_progress'], true),
        ];
    }
}
