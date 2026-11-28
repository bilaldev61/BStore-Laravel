<?php

namespace App\Http\Controllers\Admin\Web;

use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Customers screen of the Blade admin panel.
 *
 * Replaces what the admin users API endpoint used to serve for the React panel:
 * search, role and status filters, role changes, activation and deletion, and the
 * per-customer order history drawer the layout renders.
 */
class AdminWebCustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        // Buyers only. Panel operators (staff / administrators) live on the Team &
        // access screen, so the role column is fixed here and never reassigned from
        // this page.
        $customers = User::query()
            ->where('role', UserRole::Customer)
            ->when($search !== '', fn($query) => $query->where(
                fn($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"),
            ))
            ->when(
                $request->has('is_active'),
                fn($query) => $query->where('is_active', $request->boolean('is_active')),
            )
            ->withCount('orders')
            ->with(['orders' => fn($orders) => $orders->with('items')->latest('id')->limit(20)])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $spent = $this->spentByUser($customers->getCollection()->modelKeys());

        // `total_spent` is a reporting figure, not a column, so it is attached per
        // row rather than faked on the model. Only paid orders contribute.
        $customers->getCollection()->each(
            fn(User $user) => $user->setAttribute('total_spent', $spent->get($user->id, 0)),
        );

        return view('admin.customers', [
            'customers' => $customers,
            'customersJson' => $this->historyPayload($customers->getCollection()),
            'filters' => [
                'search' => $search,
                'is_active' => $request->has('is_active') ? $request->string('is_active')->value() : null,
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        // Only buyers reach this screen, so role is stripped even if posted: name,
        // phone and activation are the editable fields. Panel roles are managed on the
        // Team & access screen.
        $data = $request->validated();
        unset($data['role']);
        $user->update($data);

        return back()->with('status', "Saved the account of {$user->name}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete the account you are signed in with.');
        }

        if ($user->isAdmin() && $this->activeAdminCount(except: $user) <= 0) {
            return back()->with('error', 'The last administrator cannot be deleted.');
        }

        // Orders and stores keep a foreign key to the account, so an account with
        // history is deactivated instead of removed; deleting it would orphan sales.
        if ($user->orders()->withTrashed()->exists() || $user->vendors()->withTrashed()->exists()) {
            $user->update(['is_active' => false]);

            return back()->with('status', 'This account has orders or a store, so it was deactivated instead of deleted.');
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });

        return back()->with('status', "Deleted the account of {$user->name}.");
    }

    /**
     * Paid revenue per account for the rows currently on the page.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, float>
     */
    private function spentByUser(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return Order::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('payment_status', [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded])
            ->selectRaw('user_id, sum(grand_total) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn($total) => (float) $total);
    }

    /**
     * Shape the drawer consumes; kept as plain arrays so enums never reach JavaScript.
     *
     * @param  Collection<int, User>  $customers
     * @return array<int, array<string, mixed>>
     */
    private function historyPayload($customers): array
    {
        return $customers->map(fn(User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'orders_count' => (int) $user->orders_count,
            'total_spent' => (float) $user->getAttribute('total_spent'),
            'orders' => $user->orders->map(fn(Order $order) => [
                'id' => $order->id,
                'number' => $order->order_number,
                'status' => $order->status?->value,
                'payment_status' => $order->payment_status?->value,
                'date' => $order->created_at?->format('M d, Y'),
                'total_price' => (float) $order->grand_total,
                'items' => $order->items->map(fn($item) => [
                    'name' => $item->product_name_snapshot,
                    'qty' => (int) $item->quantity,
                    'price' => (float) $item->unit_price,
                ])->all(),
            ])->all(),
        ])->all();
    }

    private function activeAdminCount(?User $except = null): int
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->where('is_active', true)
            ->when($except, fn($query) => $query->whereKeyNot($except->id))
            ->count();
    }
}
