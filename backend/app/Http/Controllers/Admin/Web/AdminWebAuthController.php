<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Session login for the server-rendered admin panel.
 *
 * The React storefront authenticates with a Sanctum bearer token, which a Blade
 * form cannot attach. This controller therefore drives the default `web` guard and
 * keeps its own `logout` route name, because the panel layout posts to `route('logout')`.
 */
class AdminWebAuthController extends Controller
{
    public function showLogin(): RedirectResponse|View
    {
        if ($this->hasPanelAccess()) {
            return redirect()->route($this->landingRoute());
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'Those credentials do not match an account.',
            ]);
        }

        // Anyone can sign in to the shop with these credentials; only an enabled
        // admin or operations staff may keep the session that lands inside the panel.
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if ($user === null || ! $user->hasPanelAccess()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account has no access to the admin panel.',
            ]);
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This admin account has been deactivated.',
            ]);
        }

        $request->session()->regenerate();

        // Staff have no dashboard (it is admin-only), so send them to the products
        // screen; super admins keep the dashboard as their landing page.
        return redirect()->intended(route($this->landingRoute()));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function hasPanelAccess(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        return $user !== null && $user->hasPanelAccess();
    }

    /**
     * Route name each panel tier should land on after signing in.
     */
    private function landingRoute(): string
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        return $user?->isAdmin() ? 'admin.dashboard' : 'admin.products';
    }
}
