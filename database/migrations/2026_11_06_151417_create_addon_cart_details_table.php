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
        Schema::create('addon_cart_details', function (Blueprint $table) {
            $table->id('addon_cart_detail_id'); // INT [pk]
            $table->unsignedBigInteger('cart_id'); // INT [not null]
            $table->unsignedBigInteger('addon_id'); // INT [not null]

            // Khóa ngoại liên kết tới bảng carts
            $table->foreign('cart_id')
                  ->references('cart_id')
                  ->on('carts')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng add_ons
            $table->foreign('addon_id')
                  ->references('addon_id')
                  ->on('add_ons')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('addon_cart_details');
    }
};
