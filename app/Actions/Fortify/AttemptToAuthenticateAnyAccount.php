<?php

namespace App\Actions\Fortify;

use App\Actions\Auth\ResolvePanelAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Signs in with an email and password against every kind of account (staff,
 * then students) and stays signed in as exactly one of them. A wrong
 * password, an unknown email and the wrong kind of account all give the same
 * generic message. Throttling is Fortify's own.
 */
class AttemptToAuthenticateAnyAccount
{
    public function __construct(private readonly LoginRateLimiter $limiter) {}

    public function handle(Request $request, callable $next): mixed
    {
        $credentials = $request->only(Fortify::username(), 'password');

        foreach (ResolvePanelAccess::GUARDS as $guard) {
            if (Auth::guard($guard)->attempt($credentials, $request->boolean('remember'))) {
                $this->signOutOtherGuards($guard);

                return $next($request);
            }
        }

        $this->limiter->increment($request);

        throw ValidationException::withMessages([
            Fortify::username() => [trans('auth.failed')],
        ]);
    }

    private function signOutOtherGuards(string $signedInGuard): void
    {
        foreach (ResolvePanelAccess::GUARDS as $guard) {
            if ($guard !== $signedInGuard) {
                Auth::guard($guard)->logout();
            }
        }
    }
}
