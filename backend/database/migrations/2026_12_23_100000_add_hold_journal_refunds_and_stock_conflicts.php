<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->timestamp('overdue_notified_at')->nullable()->after('expires_at');
            $table->timestamp('refunded_at')->nullable()->after('overdue_notified_at');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')->constrained('users')->nullOnDelete();
            $table->string('refund_method', 20)->nullable()->after('refunded_by');
            $table->string('refund_note', 500)->nullable()->after('refund_method');
        });

        Schema::create('stock_hold_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // held, released, sold
            $table->boolean('closing'); // released or sold: at most one per order line
            $table->unsignedInteger('quantity');
            $table->string('reason', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('effective_at');
            $table->timestamp('created_at');
            $table->unique(['online_order_id', 'product_variant_id', 'closing'], 'stock_hold_events_once');
            $table->index(['store_id', 'product_variant_id']);
        });

        Schema::create('stock_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('online_order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->unsignedInteger('shortage');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();
            $table->index(['store_id', 'resolved_at']);
        });

        // Orders already waiting get their "held" entry.
        DB::table('online_orders')->where('online_orders.status', 'pending')
            ->join('online_order_items', 'online_order_items.online_order_id', '=', 'online_orders.id')
            ->orderBy('online_order_items.id')
            ->get(['company_id', 'store_id', 'online_order_id', 'product_variant_id', 'quantity', 'online_orders.created_at'])
            ->each(fn (object $row) => DB::table('stock_hold_events')->insert([
                'company_id' => $row->company_id, 'store_id' => $row->store_id, 'online_order_id' => $row->online_order_id,
                'product_variant_id' => $row->product_variant_id, 'type' => 'held', 'closing' => false,
                'quantity' => $row->quantity, 'reason' => 'placed', 'effective_at' => $row->created_at, 'created_at' => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_conflicts');
        Schema::dropIfExists('stock_hold_events');
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refunded_by');
            $table->dropColumn(['overdue_notified_at', 'refunded_at', 'refund_method', 'refund_note']);
        });
    }
};
