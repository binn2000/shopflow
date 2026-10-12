<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Returns of received goods to the supplier (ADR-027): stock leaves, the payable shrinks.
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity_returned')->default(0)->after('quantity_received');
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete(); // stock leaves this store
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // SRT-000001
            $table->unsignedBigInteger('total'); // credit against what we owe
            $table->string('reason', 500);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'created_at']);
            $table->index('purchase_order_id');
        });

        Schema::create('supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_cost');

            $table->unique(['supplier_return_id', 'product_variant_id'], 'supplier_return_items_return_variant_unique');
        });

        // Money paid to a supplier (ADR-027). Payables = goods received − returns − payments.
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 32)->nullable()->unique(); // PAY-000001
            $table->unsignedBigInteger('amount');
            $table->string('method', 16); // cash | bank_transfer
            $table->string('reference', 100)->nullable();
            $table->date('paid_at');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('quantity_returned');
        });
    }
};
