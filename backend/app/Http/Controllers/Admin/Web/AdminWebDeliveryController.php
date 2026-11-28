<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Delivery screen of the Blade admin panel.
 *
 * Fulfilment is modelled here as a courier name and a tracking code on shipments
 * attached to sub-orders, so the screen is built around that table: who is
 * carrying it, which code to follow, and when it was handed over or received.
 */
class AdminWebDeliveryController extends Controller
{
    private const STATUSES = ['pending', 'picked_up', 'in_transit', 'delivered', 'failed'];

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $shipments = Shipment::query()
            ->with(['subOrder.order:id,order_number'])
            ->when($request->filled('status'), fn($query) => $query->where('status', $request->string('status')->value()))
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('tracking_code', 'like', "%{$search}%")
                    ->orWhere('courier_name', 'like', "%{$search}%")
                    ->orWhereHas('subOrder', fn($q) => $q->where('sub_order_number', 'like', "%{$search}%")),
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // The pending column is what an admin actually acts on: shipped sub-orders that
        // never got a courier assigned.
        $unassigned = SubOrder::query()
            ->with(['order:id,order_number'])
            ->whereIn('status', ['confirmed', 'processing', 'shipped'])
            ->doesntHave('shipments')
            ->latest('id')
            ->limit(25)
            ->get();

        return view('admin.delivery', [
            'shipments' => $shipments,
            'unassigned' => $unassigned,
            'statuses' => self::STATUSES,
            'filters' => ['search' => $search, 'status' => $request->string('status')->value()],
            'couriers' => Shipment::query()
                ->whereNotNull('courier_name')
                ->selectRaw('courier_name, count(*) as shipments_count, max(delivered_at) as last_delivered')
                ->groupBy('courier_name')
                ->orderByDesc('shipments_count')
                ->get(),
            'totals' => [
                'count' => Shipment::query()->count(),
                'in_transit' => Shipment::query()->where('status', 'in_transit')->count(),
                'delivered' => Shipment::query()->where('status', 'delivered')->count(),
                'unassigned' => $unassigned->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $request->validate([
            'sub_order_id' => ['required', 'exists:sub_orders,id'],
            'courier_name' => ['required', 'string', 'max:255'],
            'tracking_code' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:' . implode(',', self::STATUSES)],
        ]);

        Shipment::create($payload + ['shipped_at' => now()]);

        return back()->with('status', 'Shipment created.');
    }

    public function update(Request $request, Shipment $shipment): RedirectResponse
    {
        $payload = $request->validate([
            'courier_name' => ['required', 'string', 'max:255'],
            'tracking_code' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:' . implode(',', self::STATUSES)],
        ]);

        if ($payload['status'] === 'delivered' && $shipment->delivered_at === null) {
            $payload['delivered_at'] = now();
        }

        $shipment->update($payload);

        return back()->with('status', 'Shipment updated.');
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $shipment->delete();

        return back()->with('status', 'Shipment removed.');
    }
}
