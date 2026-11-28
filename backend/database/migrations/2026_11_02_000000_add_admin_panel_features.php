<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storage the admin panel needs beyond the core marketplace tables.
 *
 * Adds banners, site settings (the currency and order auto-delete screens),
 * seller blocking and review replies, so those screens have somewhere to read
 * from and write to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('image_path');
            $table->string('link_url')->nullable();
            $table->string('placement')->default('home_hero');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::table('vendors', function (Blueprint $table) {
            // The panel blocks a store without deleting its account, and records who
            // approved it, which the onboarding flow never stored before.
            $table->boolean('is_blocked')->default(false)->after('status');
            $table->string('blocked_reason')->nullable()->after('is_blocked');
            $table->foreignId('approved_by_user_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('product_reviews', function (Blueprint $table) {
            $table->text('reply')->nullable()->after('is_approved');
            $table->timestamp('replied_at')->nullable()->after('reply');
            $table->foreignId('replied_by_user_id')->nullable()->after('replied_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replied_by_user_id');
            $table->dropColumn(['reply', 'replied_at']);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by_user_id');
            $table->dropColumn(['is_blocked', 'blocked_reason']);
        });

        Schema::dropIfExists('banners');
        Schema::dropIfExists('settings');
    }
};
