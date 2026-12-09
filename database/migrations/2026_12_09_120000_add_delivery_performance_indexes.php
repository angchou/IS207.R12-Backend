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
        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->index(['order_id', 'order_status_id', 'status_id'], 'idx_order_statuses_order_latest_status');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['delivery_id', 'order_id'], 'idx_orders_delivery_order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('idx_orders_delivery_order_id');
        });

        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->dropIndex('idx_order_statuses_order_latest_status');
        });
    }
};
