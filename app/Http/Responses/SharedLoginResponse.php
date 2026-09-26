<?php

namespace App\Http\Responses;

use App\Actions\Auth\ResolvePanelAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a person goes right after signing in:
 *  - no panel they may enter: signed out again, with a clear message;
 *  - the address they were trying to reach, if they may open it;
 *  - the one panel they may enter, or their preferred one (see
 *    ResolvePanelAccess::preferredPanel());
 *  - a genuine choice between several: the "choose where to go" screen.
 */
class SharedLoginResponse implements LoginResponse
{
    public function __construct(private readonly ResolvePanelAccess $access) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $panels = $this->access->accessiblePanels();
        $intended = $request->session()->pull('url.intended');

        if ($panels->isEmpty()) {
            $this->access->signOutEverywhere();

            return redirect()->route('login')
                ->withErrors(['email' => 'This account does not have access to any part of the system. Please contact your school administrator.'])
                ->withInput($request->only('email'));
        }

        $destination = match (true) {
            is_string($intended) && $this->access->mayVisit($intended) => $intended,
            ($preferred = $this->access->preferredPanel($panels)) !== null => $preferred['url'],
            default => route('panel.choose'),
        };

        if ($request->inertia()) {
            // the panels are not Inertia pages, so the browser must load them in full
            return Inertia::location($destination);
        }

        return $request->wantsJson()
            ? response()->json(['redirect' => $destination])
            : redirect()->to($destination);
    }
}
