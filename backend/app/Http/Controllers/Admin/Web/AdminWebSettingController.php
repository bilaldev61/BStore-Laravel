<?php

namespace App\Http\Controllers\Admin\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Models\VendorInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

/**
 * Site settings screens of the Blade admin panel: currency and order auto-delete.
 *
 * Both write to the `settings` table through the Setting model, which is what the
 * `setting()` helper - and therefore `currency_symbol()` - reads on every request.
 */
class AdminWebSettingController extends Controller
{
    public function currency(): View
    {
        return view('admin.currency', [
            'currency' => [
                'code' => currency_code(),
                'symbol' => currency_symbol(),
                'decimals' => setting_int('currency_decimals', 2),
            ],
            'prices' => [
                'products' => VendorInventory::query()->count(),
                'lowest' => (float) VendorInventory::query()->min('price'),
                'highest' => (float) VendorInventory::query()->max('price'),
            ],
        ]);
    }

    public function saveCurrency(Request $request): RedirectResponse
    {
        $payload = $request->validate([
            'code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'symbol' => ['required', 'string', 'max:6'],
            'decimals' => ['required', 'integer', 'min:0', 'max:4'],
        ]);

        // Symbols are used inside template strings in the panel's charts, so a quote or
        // backslash in the value would break the page.
        $payload['symbol'] = str_replace(['"', "'", '\\', '`', '{{', '}}'], '', $payload['symbol']);

        Setting::put('currency_code', strtoupper($payload['code']));
        Setting::put('currency_symbol', $payload['symbol']);
        Setting::put('currency_decimals', (string) $payload['decimals']);

        return back()->with('status', 'Currency settings saved. The storefront picks them up on the next request.');
    }

    public function autoDelete(): View
    {
        return view('admin.auto-delete', [
            'settings' => [
                'enabled' => setting_bool('auto_delete_enabled', false),
                'days' => setting_int('auto_delete_days', 30),
                'statuses' => setting('auto_delete_statuses', 'cancelled'),
            ],
            'impact' => [
                'older' => Order::query()
                    ->where('status', 'cancelled')
                    ->where('created_at', '<', now()->subDays(setting_int('auto_delete_days', 30)))
                    ->count(),
                'total' => Order::query()->count(),
            ],
        ]);
    }

    public function saveAutoDelete(Request $request): RedirectResponse
    {
        $payload = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
            'statuses' => ['required', 'string', 'max:255'],
        ]);

        Setting::put('auto_delete_enabled', $request->boolean('enabled') ? '1' : '0');
        Setting::put('auto_delete_days', (string) $payload['days']);
        Setting::put('auto_delete_statuses', strtolower($payload['statuses']));

        return back()->with('status', 'Auto-delete settings saved.');
    }

    /**
     * Runs the scheduled command immediately so the admin sees the effect without
     * waiting for the next night's schedule.
     */
    public function runAutoDelete(): RedirectResponse
    {
        $exitCode = Artisan::call('orders:purge-old', ['--force' => true]);

        return back()->with(
            $exitCode === 0 ? 'status' : 'error',
            $exitCode === 0 ? trim(Artisan::output()) : 'The purge command failed. Check the log.'
        );
    }
}
