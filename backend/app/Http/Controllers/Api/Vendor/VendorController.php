<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use App\Services\VendorStoreService;
use Illuminate\Http\Request;

abstract class VendorController extends Controller
{
    public function __construct(private readonly VendorStoreService $stores) {}

    /**
     * Resolve the store the caller may work on, rejecting the request when
     * their role on it does not carry the capability the action needs.
     *
     * The permission is a required argument on purpose: a new vendor endpoint
     * cannot read store data without naming what it is allowed to do.
     */
    protected function vendor(Request $request, string $permission): Vendor
    {
        return $this->stores->forUserOrAbort($this->user($request), $permission);
    }

    /**
     * The caller's membership on a store they have already been given access to.
     */
    protected function membership(Request $request, Vendor $vendor): ?VendorStaff
    {
        return $this->stores->membership($this->user($request), $vendor);
    }

    protected function user(Request $request): User
    {
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }
}
