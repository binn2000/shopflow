<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Applied on creation and immutable afterwards (corrections = a new adjustment).
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // ADJ-000001, set right after insert
            $table->string('reason', 32); // App\Enums\StockAdjustmentReason
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['store_id', 'created_at']);
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('counted_quantity')->nullable(); // set when entered as a stock count
            $table->integer('quantity_change'); // signed, never 0
            $table->unsignedInteger('quantity_before');
            $table->unsignedInteger('quantity_after');

            $table->unique(['stock_adjustment_id', 'product_variant_id'], 'stock_adj_items_adj_variant_unique'); // default name > 64 chars
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');
    }
};
