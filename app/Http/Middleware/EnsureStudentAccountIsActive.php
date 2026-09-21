<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a student out of the CBT screens if their school has been deactivated
 * while they were signed in (the panels refuse them through canAccessPanel()).
 */
class EnsureStudentAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $student = $request->user('student');

        if ($student && ! $student->hasActiveAccount()) {
            auth()->guard('student')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'This account is no longer active.'], 403)
                : redirect()->route('login')->withErrors(['email' => 'This account does not have access to any part of the system. Please contact your school administrator.']);
        }

        return $next($request);
    }
}
