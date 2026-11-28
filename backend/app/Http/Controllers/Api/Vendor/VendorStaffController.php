<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Enums\VendorStaffRole;
use App\Http\Requests\Vendor\StoreVendorStaffRequest;
use App\Http\Requests\Vendor\UpdateVendorStaffRequest;
use App\Http\Resources\VendorStaffResource;
use App\Models\VendorStaff;
use App\Services\VendorStaffService;
use App\Services\VendorStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The owner's view of the people working on the store.
 *
 * Every action needs `staff.manage`, which only the owner role carries, so a
 * manager or a stock keeper can never widen their own reach.
 */
class VendorStaffController extends VendorController
{
    public function __construct(
        private readonly VendorStaffService $team,
        VendorStoreService $stores,
    ) {
        parent::__construct($stores);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $vendor = $this->vendor($request, VendorStaffRole::STAFF_MANAGE);

        // The owner leads the list, then members in the order they were added.
        $members = $vendor->staff()
            ->with(['user:id,name,email,phone', 'inviter:id,name'])
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END, id', [VendorStaffRole::Owner->value])
            ->get();

        return VendorStaffResource::collection($members);
    }

    public function store(StoreVendorStaffRequest $request): JsonResponse
    {
        $vendor = $this->vendor($request, VendorStaffRole::STAFF_MANAGE);

        $member = $this->team->attach($vendor, $this->user($request), $request->email(), $request->role());

        return VendorStaffResource::make($member)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateVendorStaffRequest $request, VendorStaff $member): VendorStaffResource
    {
        $this->authorizeMember($request, $member);

        return VendorStaffResource::make($this->team->changeRole($member, $request->role()));
    }

    public function destroy(Request $request, VendorStaff $member): Response
    {
        $this->authorizeMember($request, $member);

        $this->team->detach($member);

        return response()->noContent();
    }

    /**
     * A staff row is only reachable through the store the caller manages.
     */
    private function authorizeMember(Request $request, VendorStaff $member): void
    {
        $vendor = $this->vendor($request, VendorStaffRole::STAFF_MANAGE);

        abort_unless($member->vendor_id === $vendor->id, 404);
    }
}
