<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A completed POS sale (ADR-020). Totals are a snapshot computed by App\Pricing\PriceCalculator
        // at checkout; money is integer VND (ADR-013).
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // ORD-000001
            $table->string('status', 16); // App\Enums\OrderStatus
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();

            $table->unsignedBigInteger('gross_total');
            $table->unsignedBigInteger('line_discount_total');
            $table->unsignedBigInteger('subtotal');
            $table->string('order_discount_type', 8)->nullable(); // percent | amount
            $table->unsignedBigInteger('order_discount_value')->nullable();
            $table->unsignedBigInteger('order_discount');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('vat_total');
            $table->json('vat_breakdown'); // {"10": 9091, "8": 741}
            $table->unsignedBigInteger('paid_total'); // = total (payments applied)
            $table->unsignedBigInteger('change_due'); // cash given back

            // Discount above the cashier limit: who allowed it, and the single-use approval token id.
            $table->foreignId('discount_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('discount_approval_nonce', 32)->nullable()->unique();

            // Idempotency (ADR-020): the app's sale key; a retried request returns the same order.
            $table->char('idempotency_key', 36);
            $table->char('request_hash', 64);

            $table->string('note', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['store_id', 'created_at']);
            $table->index(['store_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            // Snapshot at sale time: later catalog edits must not change past receipts.
            $table->string('product_name', 255);
            $table->string('variant_name', 120);
            $table->string('sku', 64);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('cost_price')->nullable();
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('gross');
            $table->string('discount_type', 8)->nullable();
            $table->unsignedBigInteger('discount_value')->nullable();
            $table->unsignedBigInteger('line_discount');
            $table->unsignedBigInteger('order_discount_share');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('vat');

            $table->unique(['order_id', 'product_variant_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('method', 16); // App\Enums\PaymentMethod
            $table->unsignedBigInteger('amount'); // applied to the order
            $table->unsignedBigInteger('tendered'); // given by the customer (> amount only for cash)
            $table->unsignedBigInteger('change'); // tendered − amount
            $table->string('reference', 100)->nullable(); // card slip / transfer reference
            $table->string('status', 16); // App\Enums\PaymentStatus
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
