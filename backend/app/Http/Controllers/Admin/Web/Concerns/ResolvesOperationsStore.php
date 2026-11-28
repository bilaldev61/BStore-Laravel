<?php

namespace App\Http\Controllers\Admin\Web\Concerns;

use App\Models\Vendor;

/**
 * Resolves the single store the operations screens act on.
 *
 * The panel runs one platform-owned store, so a super admin edits their own store
 * row and staff fall through to the first store. Both paths reach the same vendor.
 */
trait ResolvesOperationsStore
{
    protected function operationsStore(): Vendor
    {
        return auth()->user()?->store
            ?? Vendor::query()->orderBy('id')->firstOrFail();
    }
}
