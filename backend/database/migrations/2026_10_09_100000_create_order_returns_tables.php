<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partial returns of a completed sale (ADR-027). Immutable documents; refunds are integer VND.
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // RET-000001
            $table->string('reason', 500);
            $table->string('refund_method', 16); // App\Enums\PaymentMethod: how the money went back
            $table->unsignedBigInteger('refund_amount');
            $table->unsignedBigInteger('refund_vat');
            $table->boolean('restock'); // goods went back on the shelf (sale_return) or were written off
            $table->string('note', 500)->nullable();
            $table->char('idempotency_key', 36)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['store_id', 'created_at']);
            $table->index('order_id');
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('refund_amount'); // VAT included
            $table->unsignedBigInteger('refund_vat');
            $table->unsignedBigInteger('cost_price')->nullable(); // snapshot from the order line

            $table->unique(['order_return_id', 'order_item_id'], 'order_return_items_return_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
