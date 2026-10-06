<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->nullable()->unique(); // CUS-000001
            $table->string('name', 120);
            $table->string('phone', 20)->nullable(); // normalised digits, e.g. 0912345678 (App\Support\Phone)
            $table->string('email', 255)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes(); // orders will reference customers

            // Include soft-deleted rows (a deleted customer's phone/email stays reserved; restore instead).
            $table->unique(['company_id', 'phone']);
            $table->unique(['company_id', 'email']);
            $table->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
