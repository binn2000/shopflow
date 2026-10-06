<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SKU/price/cost move from products to their default variant (ADR-014).
     * Existing rows (including soft-deleted products) get a "Default" variant with the same values.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO product_variants
                (company_id, product_id, name, sku, price, cost_price, is_default, is_active, sort_order, created_at, updated_at, deleted_at)
            SELECT company_id, id, 'Default', sku, price, cost_price, 1, 1, 0, created_at, updated_at, deleted_at
            FROM products
        SQL);

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'sku']);
            $table->dropColumn(['sku', 'price', 'cost_price']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku', 64)->nullable()->after('name');
            $table->unsignedBigInteger('price')->default(0)->after('description');
            $table->unsignedBigInteger('cost_price')->nullable()->after('price');
        });

        DB::statement(<<<'SQL'
            UPDATE products p
            JOIN product_variants v ON v.product_id = p.id AND v.is_default = 1
            SET p.sku = v.sku, p.price = v.price, p.cost_price = v.cost_price
        SQL);

        Schema::table('products', function (Blueprint $table) {
            $table->unique(['company_id', 'sku']);
        });

        // The table itself belongs to the previous migration; only undo the data move.
        DB::table('product_variants')->delete();
    }
};
