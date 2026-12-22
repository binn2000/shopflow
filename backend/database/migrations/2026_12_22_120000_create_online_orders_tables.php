<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('description');
        });

        // A request from the public shop. It becomes a sale (orders) only when staff complete it.
        Schema::create('online_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->uuid('uuid')->unique(); // public reference, also the Idempotency-Key of the sale
            $table->string('code', 32)->nullable()->unique(); // WEB-000001
            $table->string('status', 16); // App\Enums\OnlineOrderStatus
            $table->string('customer_name', 120);
            $table->string('phone', 20);
            $table->string('address', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('total');
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['store_id', 'status']);
            $table->index(['company_id', 'phone', 'status']);
        });

        Schema::create('online_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('product_name', 200);
            $table->string('variant_name', 120);
            $table->unsignedBigInteger('unit_price'); // the price the customer was shown, VAT included
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('total');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_order_items');
        Schema::dropIfExists('online_orders');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
