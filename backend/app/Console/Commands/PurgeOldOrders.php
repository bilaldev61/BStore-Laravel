<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;

/**
 * Archives old orders of the statuses selected on the auto-delete settings screen.
 *
 * Orders are soft deleted, so the history a store or customer may still reference stays
 * in the database. What is deleted, and whether the job runs at all, comes from the
 * Auto-delete screen of the admin panel.
 */
class PurgeOldOrders extends Command
{
    protected $signature = 'orders:purge-old {--force : Run even when auto-delete is switched off}';

    protected $description = 'Soft-delete orders older than the configured window';

    public function handle(): int
    {
        if (! setting_bool('auto_delete_enabled', false) && ! $this->option('force')) {
            $this->line('Auto-delete is switched off in the admin panel; nothing was removed.');

            return self::SUCCESS;
        }

        $days = setting_int('auto_delete_days', 30);
        $statuses = collect(explode(',', setting('auto_delete_statuses', 'cancelled')))
            ->map(fn(string $value) => trim($value))
            ->filter()
            ->map(function (string $value) {
                try {
                    return OrderStatus::from($value);
                } catch (\ValueError) {
                    $this->warn("Ignored unknown status “{$value}”.");

                    return null;
                }
            })
            ->filter()
            ->all();

        if ($statuses === []) {
            $this->line('No valid statuses configured; nothing was removed.');

            return self::SUCCESS;
        }

        $orders = Order::query()
            ->whereIn('status', $statuses)
            ->where('created_at', '<', now()->subDays($days))
            ->get();

        foreach ($orders as $order) {
            $order->delete();
        }

        $this->info("Archived {$orders->count()} order(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
