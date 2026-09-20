<?php

namespace App\Http\Controllers\Student;

use App\Actions\Cbt\AttemptState;
use App\Actions\Cbt\BuildCbtPaper;
use App\Actions\Cbt\CbtAttemptException;
use App\Actions\Cbt\FinalizeExpiredCbtAttempts;
use App\Actions\Cbt\ManageAttemptSession;
use App\Actions\Cbt\RecordCbtAttemptEvents;
use App\Actions\Cbt\SaveCbtAnswers;
use App\Actions\Cbt\SubmitCbtAttempt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\RecordCbtEventsRequest;
use App\Http\Requests\Student\SaveCbtAnswersRequest;
use App\Http\Requests\Student\SubmitCbtAttemptRequest;
use App\Models\CbtAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The screen a student takes the CBT on, and the calls it makes. Every attempt
 * is looked up through the signed-in student (another student's attempt is a
 * 404), and every write must carry the attempt's session token and pass the
 * server's checks - nothing about score, time or identity comes from the browser.
 */
class CbtAttemptController extends Controller
{
    public function __construct(
        private readonly FinalizeExpiredCbtAttempts $expiry,
        private readonly ManageAttemptSession $session,
    ) {}

    public function take(Request $request, BuildCbtPaper $paper, int $attempt): Response|RedirectResponse
    {
        $attempt = $this->attempt($request, $attempt);
        $this->expiry->one($attempt);
        $attempt = $attempt->fresh(['cbtTest.course']);

        if (! $attempt->isInProgress()) {
            return redirect()->route('student.cbt.attempts.complete', $attempt->id);
        }

        $token = $this->claimedToken($attempt);

        if ($token === null) {
            try {
                $token = $this->session->open($attempt);
            } catch (CbtAttemptException $exception) {
                // another window has it: show the "continue here?" screen, and no questions
                return $this->page('student/cbt/take', [
                    'cbt' => $this->cbtInfo($attempt),
                    'attempt' => ['id' => $attempt->id],
                    'conflict' => ['can_take_over' => $exception->context['can_take_over'] ?? false],
                ]);
            }
        }

        return $this->page('student/cbt/take', [
            'cbt' => $this->cbtInfo($attempt),
            'attempt' => ['id' => $attempt->id] + AttemptState::for($attempt),
            'token' => $token,
            'paper' => $paper->handle($attempt),
        ]);
    }

    /**
     * Takes the attempt over from another window, on purpose.
     */
    public function claim(Request $request, int $attempt): RedirectResponse
    {
        $attempt = $this->attempt($request, $attempt);

        try {
            $token = $this->session->claim($attempt);
        } catch (CbtAttemptException $exception) {
            return back()->withErrors(['session' => $exception->getMessage()]);
        }

        // handed to the next request through the server session, never through the URL
        session()->put("cbt.claimed.{$attempt->id}", $token);

        return redirect()->route('student.cbt.attempts.take', $attempt->id);
    }

    public function heartbeat(Request $request, int $attempt): JsonResponse
    {
        $attempt = $this->attempt($request, $attempt);
        $this->expiry->one($attempt);

        return $this->respond(fn (): array => $this->session->heartbeat($attempt->fresh(), $this->token($request)));
    }

    public function answers(SaveCbtAnswersRequest $request, SaveCbtAnswers $save, int $attempt): JsonResponse
    {
        $attempt = $this->attempt($request, $attempt);

        return $this->respond(fn (): array => $save->handle($attempt, $this->token($request), $request->validated('answers')));
    }

    public function events(RecordCbtEventsRequest $request, RecordCbtAttemptEvents $record, int $attempt): JsonResponse
    {
        $attempt = $this->attempt($request, $attempt);

        return $this->respond(fn (): array => $record->handle($attempt, $this->token($request), $request->validated('events')));
    }

    /**
     * Sent as the page closes, so the next window can continue straight away.
     * (Beacons cannot set headers, so the token comes in the body.)
     */
    public function release(Request $request, int $attempt): JsonResponse
    {
        $this->session->release($this->attempt($request, $attempt), $request->input('token'));

        return response()->json(['released' => true]);
    }

    public function submit(SubmitCbtAttemptRequest $request, SubmitCbtAttempt $submit, int $attempt): JsonResponse
    {
        $attempt = $this->attempt($request, $attempt);

        return $this->respond(fn (): array => $submit->handle($attempt, $this->token($request), $request->validated('manifest')));
    }

    public function complete(Request $request, int $attempt): Response|RedirectResponse
    {
        $attempt = $this->attempt($request, $attempt);
        $this->expiry->one($attempt);
        $attempt = $attempt->fresh(['cbtTest.course']);

        if ($attempt->isInProgress()) {
            return redirect()->route('student.cbt.attempts.take', $attempt->id);
        }

        // no score: results are not shown to students
        return $this->page('student/cbt/complete', [
            'cbt' => $this->cbtInfo($attempt),
            'outcome' => [
                'status' => $attempt->status,
                'reason' => $attempt->finalized_reason,
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                'answered' => $attempt->answers()->whereNotNull('cbt_option_id')->count(),
                'total' => $attempt->cbtTest->questions()->count(),
            ],
        ]);
    }

    /**
     * The attempt, only if it belongs to the signed-in student.
     */
    protected function attempt(Request $request, int $id): CbtAttempt
    {
        return $request->user('student')->cbtAttempts()->with('cbtTest')->findOrFail($id);
    }

    protected function token(Request $request): ?string
    {
        return $request->header('X-Attempt-Token');
    }

    /**
     * The token handed over by a deliberate takeover, if this request follows one.
     */
    protected function claimedToken(CbtAttempt $attempt): ?string
    {
        $claimed = session()->pull("cbt.claimed.{$attempt->id}");

        return $claimed !== null && $attempt->session_token !== null && hash_equals($attempt->session_token, $claimed) ? $claimed : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function cbtInfo(CbtAttempt $attempt): array
    {
        $cbt = $attempt->cbtTest;

        return [
            'id' => $cbt->id,
            'title' => $cbt->title,
            'type' => $cbt->type,
            'course_code' => $cbt->course->code,
            'course_title' => $cbt->course->title,
            'duration_minutes' => $cbt->duration_minutes,
        ];
    }

    /**
     * An Inertia page that must never be cached (it carries the questions).
     *
     * @param  array<string, mixed>  $props
     */
    protected function page(string $component, array $props): Response
    {
        return Inertia::render($component, $props)->toResponse(request())->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  callable(): array<string, mixed>  $callback
     */
    protected function respond(callable $callback): JsonResponse
    {
        try {
            return response()->json($callback())->header('Cache-Control', 'no-store');
        } catch (CbtAttemptException $exception) {
            return response()->json($exception->toPayload(), $exception->status);
        }
    }
}
