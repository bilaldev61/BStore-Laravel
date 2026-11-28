<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Enums\VendorStaffRole;
use App\Http\Requests\Vendor\UpdateVendorProfileRequest;
use App\Http\Resources\VendorResource;
use App\Services\VendorStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VendorProfileController extends VendorController
{
    public function __construct(private readonly VendorStoreService $stores)
    {
        parent::__construct($stores);
    }

    /**
     * Describe the store the caller works on, or `null` when they have none.
     *
     * The role and its capabilities travel with the store because they decide
     * which tabs and actions the Seller Center shows.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $vendor = $this->stores->find($user);
        $membership = $vendor === null ? null : $this->stores->membership($user, $vendor);

        return response()->json([
            'data' => $vendor === null ? null : VendorResource::make($vendor)->resolve($request),
            'role' => $membership?->role->value,
            'is_owner' => $membership?->isOwner() ?? false,
            'permissions' => $membership?->role->permissions() ?? [],
        ]);
    }

    public function update(UpdateVendorProfileRequest $request): VendorResource
    {
        $vendor = $this->vendor($request, VendorStaffRole::STORE_MANAGE);
        $vendor->update($request->safe()->only(['store_name']));

        return VendorResource::make($vendor->refresh());
    }
}
