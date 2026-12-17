<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The cash drawer (ADR-031): a shift is the period between "open the drawer with this float" and "count what
        // is in it". Cash that moves in that period is derived from the sales, returns and cancellations of the
        // store; only the counted amount, the expected amount at closing and their difference are stored.
        Schema::create('cash_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            // = store_id while the shift is open, NULL once closed: the unique index allows one open shift per store.
            $table->unsignedBigInteger('open_store_id')->nullable()->unique();
            $table->string('code', 32)->nullable()->unique(); // SHF-000001
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->unsignedBigInteger('opening_float');
            $table->string('open_note', 255)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('counted_cash')->nullable();
            $table->bigInteger('expected_cash')->nullable(); // snapshot at closing
            $table->bigInteger('difference')->nullable(); // counted − expected
            $table->string('close_note', 500)->nullable();
            $table->timestamps();

            $table->index(['store_id', 'opened_at']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_shift_id')->constrained()->restrictOnDelete();
            $table->string('type', 8); // pay_in | pay_out
            $table->unsignedBigInteger('amount');
            $table->string('reason', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('cash_shift_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_shifts');
    }
};
