<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-021: draft → ordered → partially_received → received; cancelled (nothing received) /
        // closed (rest no longer expected). Stock enters only through goods receipts.
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete(); // receiving store
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // PO-000001
            $table->string('status', 24); // App\Enums\PurchaseOrderStatus
            $table->date('expected_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('total'); // Σ quantity_ordered × unit_cost, integer VND
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ordered_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('status_reason', 500)->nullable(); // why cancelled / closed
            $table->timestamps();

            $table->index(['store_id', 'status']);
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity_ordered');
            $table->unsignedInteger('quantity_received')->default(0); // running total of receipts
            $table->unsignedBigInteger('unit_cost'); // agreed price, integer VND

            $table->unique(['purchase_order_id', 'product_variant_id'], 'po_items_po_variant_unique');
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // GRN-000001
            $table->unsignedBigInteger('total'); // Σ quantity × unit_cost
            $table->string('note', 500)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('purchase_order_id');
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost'); // invoice price of this receipt

            $table->unique(['goods_receipt_id', 'product_variant_id'], 'grn_items_grn_variant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
