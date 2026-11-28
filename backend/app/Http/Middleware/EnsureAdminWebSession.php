<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the server-rendered admin panel.
 *
 * The panel authenticates through the default `web` session guard because Blade
 * forms cannot attach an Authorization header, and the views read `Auth::user()`
 * directly. The API guard cannot be reused here: `EnsureUserIsAdmin` answers
 * 401/403 as JSON, which a browser would render as a raw error object instead of
 * showing the login page.
 */
class EnsureAdminWebSession
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return redirect()->route('admin.login')
                ->with('error', 'Please sign in to access the admin area.');
        }

        if (! $user->hasPanelAccess()) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('admin.login')
                ->with('error', 'You do not have admin access.');
        }

        // Deactivation is stored as is_active = false, so that is the only flag
        // checked here; a blocked account is simply an inactive one.
        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('admin.login')
                ->with('error', 'This admin account has been deactivated.');
        }

        return $next($request);
    }
}
