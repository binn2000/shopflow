<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedBigInteger('fee');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::table('online_orders', function (Blueprint $table) {
            // The name as chosen: an area may be renamed or deleted later.
            $table->string('delivery_area', 100)->nullable()->after('address');
        });

        // What the payment provider told us, once per bank transaction.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('external_id', 64);
            $table->foreignId('online_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('content', 500)->nullable();
            $table->string('result', 30);
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropColumn('delivery_area'));
        Schema::dropIfExists('delivery_areas');
    }
};
