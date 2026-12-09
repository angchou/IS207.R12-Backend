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
        Schema::create('banners', function (Blueprint $table): void {
            $table->id('banner_id');
            $table->string('banner_title', 255);
            $table->boolean('is_active')->default(false);
            $table->enum('source_type', ['PRODUCT', 'COMBO', 'CUSTOM'])->default('CUSTOM');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_size_id')->nullable();
            $table->unsignedBigInteger('combo_id')->nullable();
            $table->string('hero_badge', 255)->default('');
            $table->string('headline_main', 255)->default('');
            $table->string('headline_highlight', 255)->default('');
            $table->string('headline_sub', 255)->default('');
            $table->string('description', 255)->nullable();
            $table->string('primary_cta_text', 100)->default('Order Online Now');
            $table->string('primary_cta_link', 255)->default('#menu-section');
            $table->string('secondary_cta_text', 100)->default('View Deals & Combos');
            $table->string('secondary_cta_link', 255)->default('#hot-combos');
            $table->string('delivery_subtext', 150)->default('25 Min Fast Delivery');
            $table->string('quality_subtext', 150)->default('100% Fresh Ingredients');
            $table->string('featured_badge', 150)->default('Featured Today');
            $table->string('featured_name', 255)->default('');
            $table->text('image')->nullable();
            $table->decimal('price', 18, 2)->default(0);
            $table->decimal('original_price', 18, 2)->default(0);
            $table->string('tag', 50)->default('hot');
            $table->enum('status', ['AVAILABLE', 'SOLD_OUT', 'HIDDEN'])->default('AVAILABLE');
            $table->integer('review_count')->default(0);
            $table->integer('total_rating')->default(0);
            $table->boolean('top_promo_enabled')->default(true);
            $table->string('top_promo_text', 255)->nullable();
            $table->timestamps();

            $table->foreign('product_id')
                ->references('product_id')
                ->on('products')
                ->onDelete('set null');

            $table->foreign('product_size_id')
                ->references('product_size_id')
                ->on('product_sizes')
                ->onDelete('set null');

            $table->foreign('combo_id')
                ->references('combo_id')
                ->on('combos')
                ->onDelete('set null');

            $table->index(['is_active', 'banner_id'], 'idx_banners_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
