<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-014: the sellable unit. Every product has >= 1 variant; exactly one is_default.
        // Inventory and order items reference product_variant_id.
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            // Denormalised for company-wide SKU uniqueness and cheap scoping.
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('sku', 64);
            $table->unsignedBigInteger('price'); // integer VND (ADR-013)
            $table->unsignedBigInteger('cost_price')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // Includes soft-deleted rows: a deleted variant's SKU stays reserved.
            $table->unique(['company_id', 'sku']);
            $table->index(['product_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
