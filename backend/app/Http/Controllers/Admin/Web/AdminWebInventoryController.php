<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Admin\Web\Concerns\ResolvesOperationsStore;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdminInventoryRequest;
use App\Models\VendorInventory;
use App\Services\VendorCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inventory screen of the Blade admin panel.
 *
 * Lists the live stock rows of the operations store and writes price / quantity /
 * availability back through VendorCatalogService::updateStock(), so the reserved-stock
 * floor, optimistic lock and sale-price guard apply to panel users exactly as they do
 * to the (now dormant) vendor API.
 */
class AdminWebInventoryController extends Controller
{
    use ResolvesOperationsStore;

    public function __construct(private readonly VendorCatalogService $catalog) {}

    public function index(Request $request): View
    {
        $store = $this->operationsStore();
        $search = $request->string('search')->trim()->value();
        $status = $request->string('status')->trim()->lower()->value();

        $inventories = VendorInventory::query()
            ->where('vendor_id', $store->id)
            ->with(['variant:id,product_id,sku,barcode', 'variant.product:id,name,slug,status'])
            ->when($search !== '', fn($query) => $query->whereHas(
                'variant.product',
                fn($product) => $product->where('name', 'like', "%{$search}%"),
            ))
            ->when($status === 'out', fn($query) => $query->where('quantity', '<=', 0))
            ->when($status === 'in', fn($query) => $query->where('quantity', '>', 0))
            ->when($status === 'unavailable', fn($query) => $query->where('is_available', false))
            ->when($status === 'available', fn($query) => $query->where('is_available', true))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.inventory', [
            'store' => $store,
            'inventories' => $inventories,
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'rows' => VendorInventory::query()->where('vendor_id', $store->id)->count(),
                'out' => VendorInventory::query()->where('vendor_id', $store->id)->where('quantity', '<=', 0)->count(),
                'unavailable' => VendorInventory::query()->where('vendor_id', $store->id)->where('is_available', false)->count(),
            ],
        ]);
    }

    public function update(UpdateAdminInventoryRequest $request, VendorInventory $inventory): RedirectResponse
    {
        abort_unless($inventory->vendor_id === $this->operationsStore()->id, 403);

        $this->catalog->updateStock($inventory, $request->payload());

        return back()->with('status', 'Stock saved.');
    }
}
