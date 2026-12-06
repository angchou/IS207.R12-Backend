<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'delivery_id')) {
                $table->unsignedBigInteger('delivery_id')->nullable()->after('account_id');
                $table->foreign('delivery_id')
                    ->references('account_id')
                    ->on('accounts')
                    ->onDelete('set null');
            }

            $table->index(['created_at', 'order_id'], 'idx_orders_created_id');
            $table->index(['delivery_id', 'created_at'], 'idx_orders_delivery_created');
            $table->index(['payment_id', 'created_at'], 'idx_orders_payment_created');
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->index(['role_id', 'created_at'], 'idx_accounts_role_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropIndex('idx_accounts_role_created');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('idx_orders_payment_created');
            $table->dropIndex('idx_orders_delivery_created');
            $table->dropIndex('idx_orders_created_id');

            if (Schema::hasColumn('orders', 'delivery_id')) {
                $table->dropForeign(['delivery_id']);
                $table->dropColumn('delivery_id');
            }
        });
    }
};
