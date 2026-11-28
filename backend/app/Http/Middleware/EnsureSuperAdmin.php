<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super-admin gate for the parts of the Blade panel operations staff must not reach.
 *
 * Runs after `admin.web`, so a user is already authenticated and enabled. Staff are
 * sent back to the products screen (a section they can always open) rather than the
 * dashboard, which itself is admin-only, so a staff member never bounces into a page
 * that redirects again.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isAdmin()) {
            return $next($request);
        }

        return redirect()->route('admin.products')
            ->with('error', 'That area is not available for your role.');
    }
}
