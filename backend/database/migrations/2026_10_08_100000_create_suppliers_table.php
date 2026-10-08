<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->nullable()->unique(); // SUP-000001
            $table->string('name', 160);
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 20)->nullable(); // normalised (App\Support\Phone), not unique
            $table->string('email', 255)->nullable();
            $table->string('tax_code', 32)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes(); // purchase orders keep their supplier

            // Includes soft-deleted rows: restore instead of re-creating.
            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
