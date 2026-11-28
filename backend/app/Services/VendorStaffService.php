<?php

namespace App\Services;

use App\Enums\VendorStaffRole;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use Illuminate\Validation\ValidationException;

/**
 * Runs the people side of a store.
 *
 * A store in the real world has a warehouse hand and an order desk, so the
 * owner adds accounts that already exist and decides how far each one reaches.
 * Ownership itself is never handed out here: it only moves through an admin.
 */
class VendorStaffService
{
    /**
     * Attach a registered account to the store with a working role.
     */
    public function attach(Vendor $vendor, User $owner, string $email, VendorStaffRole $role): VendorStaff
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => 'No account uses that email. Ask the person to register first.',
            ]);
        }

        // An account with its own store would lose it in the panel, because
        // ownership always wins when the workspace is resolved.
        if ($user->store()->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That account runs its own store and cannot work for another.',
            ]);
        }

        if ($vendor->staff()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That person already works on this store.',
            ]);
        }

        $member = $vendor->staff()->create([
            'user_id' => $user->id,
            'role' => $role,
            'invited_by_user_id' => $owner->id,
        ]);

        return $member->load(['user:id,name,email,phone', 'inviter:id,name']);
    }

    public function changeRole(VendorStaff $member, VendorStaffRole $role): VendorStaff
    {
        $this->guardOwner($member, 'The store owner always keeps full access.');

        $member->update(['role' => $role]);

        return $member->load(['user:id,name,email,phone', 'inviter:id,name']);
    }

    public function detach(VendorStaff $member): void
    {
        $this->guardOwner($member, 'The store owner cannot be removed.');

        $member->delete();
    }

    private function guardOwner(VendorStaff $member, string $message): void
    {
        if ($member->isOwner()) {
            throw ValidationException::withMessages(['role' => $message]);
        }
    }
}
