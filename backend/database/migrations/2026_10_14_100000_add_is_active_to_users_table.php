<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Staff who leave are deactivated, not deleted: their sales, receipts and audit entries keep pointing at them
        // (ADR-030). An inactive user cannot sign in and loses every token.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('company_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
