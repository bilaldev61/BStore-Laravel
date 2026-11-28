<?php

namespace App\Services;

use App\Enums\VendorStaffRole;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;

/**
 * Owns the link between an account and the store it may work on.
 *
 * The platform runs one store: it is created by the seeder and owned by an
 * administrator, and an account cannot register one of its own. An owner may
 * still hand the day to day work to staff through the `vendor_staff` pivot, so
 * every Seller Center route passes here, and ownership and delegated access are
 * checked in one place against the capabilities named on {@see VendorStaffRole}.
 */
class VendorStoreService
{
    /** @var array<string, VendorStaff|null> Memberships already looked up for this request. */
    private array $memberships = [];

    /**
     * The store the caller may work on, or `null` when they have none.
     */
    public function workspace(User $user): ?Vendor
    {
        // Ownership wins: an account that runs its own store never lands by
        // accident on a store somebody invited it to.
        if (($owned = $user->store()->first()) !== null) {
            return $owned;
        }

        // Staff normally work one store; when they were invited to several, the
        // newest invitation is the one the panel opens.
        return $user->staffMemberships()
            ->with('vendor')
            ->latest('id')
            ->get()
            ->first(fn(VendorStaff $member): bool => $member->vendor !== null && ! $member->vendor->trashed())
            ?->vendor;
    }

    /**
     * The caller's store, or `null` when the account has none.
     */
    public function find(User $user): ?Vendor
    {
        return $this->workspace($user);
    }

    /**
     * The pivot row describing what the caller may do on a given store.
     */
    public function membership(User $user, Vendor $vendor): ?VendorStaff
    {
        $key = $user->id . ':' . $vendor->id;

        if (! array_key_exists($key, $this->memberships)) {
            $this->memberships[$key] = $vendor->staff()->where('user_id', $user->id)->first()
                // An owner whose mirrored row is missing must not be locked out
                // of its own store; only the owner column can stand in for it.
                ?? ($vendor->user_id === $user->id ? $this->syntheticOwner($user, $vendor) : null);
        }

        return $this->memberships[$key];
    }

    /**
     * The caller's store, rejecting the request when it is missing, locked or
     * when the caller's role on it does not carry the required capability.
     *
     * Every vendor route funnels through here before touching store data.
     */
    public function forUserOrAbort(User $user, string $permission): Vendor
    {
        $vendor = $this->workspace($user);

        abort_if($vendor === null, 403, 'No seller store is registered for this account.');
        abort_if(
            in_array($vendor->status, [VendorStatus::Suspended, VendorStatus::Rejected], true),
            403,
            'Your store is not active.',
        );
        // An approved store is the gate on selling, so a pending one may read its
        // own profile (that is what the onboarding screen shows) but nothing else.
        abort_if(
            $vendor->status === VendorStatus::Pending,
            403,
            'Your store is awaiting approval before it can sell.',
        );

        $membership = $this->membership($user, $vendor);

        // Reaching another store through a membership on a different one would
        // leak data, and a store with neither owner nor member row is unusable.
        abort_if($membership === null, 403, 'This account does not work on an active store.');
        abort_unless(
            $membership->can($permission),
            403,
            "Your store role ({$membership->role->label()}) does not allow {$permission}.",
        );

        return $vendor;
    }

    private function syntheticOwner(User $user, Vendor $vendor): VendorStaff
    {
        return new VendorStaff([
            'vendor_id' => $vendor->id,
            'user_id' => $user->id,
            'role' => VendorStaffRole::Owner,
        ]);
    }
}
