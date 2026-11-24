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
        Schema::create('cart_details', function (Blueprint $table) {
            $table->id('cart_detail_id'); // INT [pk]
            $table->unsignedBigInteger('cart_id'); // INT [not null]
            $table->unsignedBigInteger('product_size_id')->nullable(); // INT [nullable]
            $table->unsignedBigInteger('combo_id')->nullable(); // INT [nullable]
            $table->integer('quantity')->default(1); // INT [not null, default: 1]

            // Khóa ngoại liên kết tới bảng carts
            $table->foreign('cart_id')
                  ->references('cart_id')
                  ->on('carts')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng product_sizes
            $table->foreign('product_size_id')
                  ->references('product_size_id')
                  ->on('product_sizes')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng combos
            $table->foreign('combo_id')
                  ->references('combo_id')
                  ->on('combos')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cart_details');
    }
};
