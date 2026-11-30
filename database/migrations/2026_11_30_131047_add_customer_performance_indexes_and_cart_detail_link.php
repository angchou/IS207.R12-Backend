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
        Schema::table('addon_cart_details', function (Blueprint $table): void {
            $table->unsignedBigInteger('cart_detail_id')->nullable()->after('cart_id');

            $table->foreign('cart_detail_id')
                ->references('cart_detail_id')
                ->on('cart_details')
                ->onDelete('cascade');

            $table->index(['cart_detail_id', 'addon_id'], 'idx_addon_cart_details_cd_addon');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->index(['status', 'category_id', 'product_id'], 'idx_products_status_category');
            $table->index(['status', 'created_at'], 'idx_products_status_created');
        });

        Schema::table('product_sizes', function (Blueprint $table): void {
            $table->index(['product_id', 'price', 'size_id'], 'idx_product_sizes_product_price');
        });

        Schema::table('product_addons', function (Blueprint $table): void {
            $table->index(['product_id', 'addon_id'], 'idx_product_addons_product_addon');
        });

        Schema::table('combos', function (Blueprint $table): void {
            $table->index(['status', 'combo_id'], 'idx_combos_status_id');
        });

        Schema::table('combo_details', function (Blueprint $table): void {
            $table->index(['combo_id', 'product_size_id', 'status'], 'idx_combo_details_combo_ps');
        });

        Schema::table('carts', function (Blueprint $table): void {
            $table->unique('account_id', 'uq_carts_account_id');
        });

        Schema::table('cart_details', function (Blueprint $table): void {
            $table->index(['cart_id', 'product_size_id', 'combo_id'], 'idx_cart_details_cart_item');
        });

        Schema::table('shipping_infos', function (Blueprint $table): void {
            $table->index(['account_id', 'info_id'], 'idx_shipping_infos_account');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['account_id', 'created_at', 'order_id'], 'idx_orders_account_created');
            $table->index(['account_id', 'rating', 'order_id'], 'idx_orders_account_rating');
        });

        Schema::table('order_details', function (Blueprint $table): void {
            $table->index(['order_id', 'order_detail_id'], 'idx_order_details_order');
        });

        Schema::table('addon_order_details', function (Blueprint $table): void {
            $table->index(['order_detail_id', 'addon_id'], 'idx_addon_order_details_od');
        });

        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->index(['order_id', 'created_at', 'order_status_id'], 'idx_order_statuses_order_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->dropIndex('idx_order_statuses_order_created');
        });

        Schema::table('addon_order_details', function (Blueprint $table): void {
            $table->dropIndex('idx_addon_order_details_od');
        });

        Schema::table('order_details', function (Blueprint $table): void {
            $table->dropIndex('idx_order_details_order');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('idx_orders_account_created');
            $table->dropIndex('idx_orders_account_rating');
        });

        Schema::table('shipping_infos', function (Blueprint $table): void {
            $table->dropIndex('idx_shipping_infos_account');
        });

        Schema::table('cart_details', function (Blueprint $table): void {
            $table->dropIndex('idx_cart_details_cart_item');
        });

        Schema::table('carts', function (Blueprint $table): void {
            $table->dropUnique('uq_carts_account_id');
        });

        Schema::table('combo_details', function (Blueprint $table): void {
            $table->dropIndex('idx_combo_details_combo_ps');
        });

        Schema::table('combos', function (Blueprint $table): void {
            $table->dropIndex('idx_combos_status_id');
        });

        Schema::table('product_addons', function (Blueprint $table): void {
            $table->dropIndex('idx_product_addons_product_addon');
        });

        Schema::table('product_sizes', function (Blueprint $table): void {
            $table->dropIndex('idx_product_sizes_product_price');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('idx_products_status_category');
            $table->dropIndex('idx_products_status_created');
        });

        Schema::table('addon_cart_details', function (Blueprint $table): void {
            $table->dropIndex('idx_addon_cart_details_cd_addon');
            $table->dropForeign(['cart_detail_id']);
            $table->dropColumn('cart_detail_id');
        });
    }
};
