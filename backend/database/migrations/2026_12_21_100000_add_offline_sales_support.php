<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-035: a sale rung up offline already left the shelf, so syncing it must never be refused for
        // lack of stock. Stock may therefore go below zero (only through an offline sale, flagged for review).
        Schema::table('inventories', function (Blueprint $table) {
            $table->integer('quantity')->default(0)->change();
        });
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->integer('quantity_before')->change();
            $table->integer('quantity_after')->change();
        });
        Schema::table('stock_adjustment_items', function (Blueprint $table) {
            $table->integer('quantity_before')->change();
            $table->integer('quantity_after')->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_offline')->default(false)->after('request_hash');
            $table->timestamp('device_sold_at')->nullable()->after('is_offline'); // the till's clock when the sale was rung up
            $table->timestamp('synced_at')->nullable()->after('device_sold_at'); // when the server received it
            $table->integer('clock_skew_seconds')->nullable()->after('synced_at'); // synced_at − device_sold_at
            $table->json('review_flags')->nullable()->after('clock_skew_seconds'); // why a manager should look
            $table->boolean('needs_review')->default(false)->after('review_flags');
            $table->index(['store_id', 'needs_review']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'needs_review']);
            $table->dropColumn(['is_offline', 'device_sold_at', 'synced_at', 'clock_skew_seconds', 'review_flags', 'needs_review']);
        });
        // The signed columns are left as they are: narrowing them would fail once a quantity is negative.
    }
};
