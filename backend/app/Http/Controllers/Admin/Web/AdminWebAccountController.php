<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Team & access screen of the Blade admin panel.
 *
 * Who can sign in to the panel, across two tiers: full administrators and operations
 * staff. The last enabled administrator can never be demoted, disabled or deleted, so
 * the install cannot lock itself out.
 */
class AdminWebAccountController extends Controller
{
    public function index(): View
    {
        return view('admin.accounts', [
            'accounts' => User::query()
                ->whereIn('role', [UserRole::Admin, UserRole::Staff])
                ->withCount(['orders'])
                ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
                ->orderBy('is_active', 'desc')
                ->orderBy('name')
                ->get(),
            'remaining' => $this->otherActiveAdmins(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::in([UserRole::Admin->value, UserRole::Staff->value])],
        ]);

        User::create([
            'name' => $payload['name'],
            'email' => $payload['email'],
            'password' => Hash::make($payload['password']),
            'role' => $payload['role'],
            'is_active' => true,
        ]);

        $label = $payload['role'] === UserRole::Staff->value ? 'Staff member' : 'Administrator';

        return back()->with('status', "{$label} “{$payload['name']}” was created.");
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->isAdmin() && $user->is_active && $this->otherActiveAdmins($user) === 0) {
            return back()->with('error', 'This is the only active administrator, so it stays enabled.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('status', $user->is_active ? 'Account enabled.' : 'Account disabled.');
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $payload = $request->validate([
            'role' => ['required', Rule::in([UserRole::Admin->value, UserRole::Staff->value])],
        ]);

        // Demoting the only active administrator would lock the panel, so it is refused.
        if (
            $payload['role'] !== UserRole::Admin->value
            && $user->isAdmin()
            && $user->is_active
            && $this->otherActiveAdmins($user) === 0
        ) {
            return back()->with('error', 'This is the only active administrator, so it cannot be demoted.');
        }

        $user->update(['role' => $payload['role'], 'is_active' => true]);

        $label = $payload['role'] === UserRole::Staff->value ? 'Operations staff' : 'Administrator';

        return back()->with('status', "{$user->name} is now {$label}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'You cannot delete the account you are signed in with.');
        }

        if ($user->isAdmin() && $this->otherActiveAdmins($user) === 0) {
            return back()->with('error', 'At least one other active administrator must remain.');
        }

        $user->update(['role' => UserRole::Customer, 'is_active' => false]);

        return back()->with('status', "“{$user->name}” no longer has panel access.");
    }

    /**
     * Active administrators apart from the one being acted on.
     */
    private function otherActiveAdmins(?User $except = null): int
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->where('is_active', true)
            ->when($except !== null, fn($query) => $query->whereKeyNot($except->getKey()))
            ->count();
    }
}
