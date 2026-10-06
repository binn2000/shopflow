<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            // One scannable code per variant (EAN/UPC/GTIN or internal). NULLs are allowed many times.
            $table->string('barcode', 64)->nullable()->after('sku');
            // Includes soft-deleted rows, same policy as SKU.
            $table->unique(['company_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'barcode']);
            $table->dropColumn('barcode');
        });
    }
};
