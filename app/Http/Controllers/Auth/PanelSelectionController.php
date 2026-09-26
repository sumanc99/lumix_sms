<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResolvePanelAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The "choose where to go" screen for people who may enter more than one
 * panel. What may be chosen is always recalculated on the server; a panel
 * that is not in that list is refused, whatever was posted.
 */
class PanelSelectionController extends Controller
{
    public function __construct(private readonly ResolvePanelAccess $access) {}

    public function show(Request $request): Response|SymfonyResponse
    {
        $panels = $this->access->accessiblePanels();

        if ($panels->isEmpty()) {
            return $this->noAccess();
        }

        if ($preferred = $this->access->preferredPanel($panels)) {
            return Inertia::location($preferred['url']);
        }

        return Inertia::render('auth/choose-panel', [
            'panels' => $panels->values()->all(),
            'name' => ($request->user('web') ?? $request->user('student'))?->name,
        ]);
    }

    public function store(Request $request): SymfonyResponse
    {
        $panels = $this->access->accessiblePanels();
        $panel = $panels->get((string) $request->input('panel'));

        abort_if($panel === null, 403);

        return Inertia::location($panel['url']);
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->access->signOutEverywhere();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function noAccess(): RedirectResponse
    {
        $this->access->signOutEverywhere();

        return redirect()->route('login')->withErrors([
            'email' => 'This account does not have access to any part of the system. Please contact your school administrator.',
        ]);
    }
}
