<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Store staff, so a store can be run by more than the account that opened it.
 *
 * Until now a store was reachable only by its owner (vendors.user_id), which
 * leaves no way to let a warehouse or order-processing person into the Seller
 * Center. Membership is a pivot carrying a role, and the owner keeps a row in it
 * as well so the permission layer has a single place to look.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 24)->default('stock_keeper');
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['vendor_id', 'user_id']);
            $table->index('user_id');
        });

        $this->backfillOwners();
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_staff');
    }

    /**
     * Every existing owner becomes an `owner` member of their own store.
     */
    private function backfillOwners(): void
    {
        $timestamp = now();

        $rows = DB::table('vendors')
            ->whereNotNull('user_id')
            ->get(['id', 'user_id'])
            ->map(fn (object $vendor): array => [
                'vendor_id' => $vendor->id,
                'user_id' => $vendor->user_id,
                'role' => 'owner',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->all();

        if ($rows !== []) {
            DB::table('vendor_staff')->insertOrIgnore($rows);
        }
    }
};
