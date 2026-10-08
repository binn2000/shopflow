<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CSV exports generated in the background (ADR-024). One row per request; the file lives on the
        // private disk until expires_at, then `exports:prune` deletes both.
        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // requester, the only one who can download
            $table->string('type', 32); // App\Enums\ExportType
            $table->string('status', 16); // App\Enums\ExportStatus
            $table->date('from_date')->nullable(); // local day, inclusive (null for snapshots like stock)
            $table->date('to_date')->nullable();
            $table->string('file_name', 120)->nullable();
            $table->string('file_path', 255)->nullable(); // on the private disk
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('error', 255)->nullable(); // user-safe message, never internals
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
