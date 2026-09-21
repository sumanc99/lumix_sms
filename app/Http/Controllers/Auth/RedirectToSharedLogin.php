<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;

/**
 * Each panel keeps its /login address (bookmarks and links still work) but it
 * only forwards to the shared login page. The address the visitor was trying to
 * reach is already remembered by the time they get here.
 */
class RedirectToSharedLogin
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->route('login');
    }
}
