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
            $table->string('fulfilment', 16)->default('pickup')->after('status'); // App\Enums\Fulfilment
            $table->unsignedBigInteger('delivery_fee')->default(0)->after('total');
            $table->string('payment_method', 16)->default('cash')->after('delivery_fee');
            $table->timestamp('paid_at')->nullable()->after('payment_method'); // a transfer staff have seen arrive
            $table->foreignId('paid_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->string('email', 160)->nullable()->after('phone');
            $table->string('locale', 5)->default('vi')->after('email');
            $table->timestamp('expires_at')->nullable()->after('paid_by'); // until then an unpaid order holds its stock
            $table->index(['store_id', 'status', 'expires_at']);
        });

        DB::table('online_orders')->whereNotNull('address')->update(['fulfilment' => 'delivery']);
        DB::table('online_orders')->where('status', 'pending')->update(['expires_at' => DB::raw('created_at + INTERVAL 24 HOUR')]);
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'status', 'expires_at']);
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['fulfilment', 'delivery_fee', 'payment_method', 'paid_at', 'email', 'locale', 'expires_at']);
        });
    }
};
