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
        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id('product_size_id'); // INT [pk]
            $table->unsignedBigInteger('size_id'); // INT [not null]
            $table->unsignedBigInteger('product_id'); // INT [not null]
            $table->decimal('price', 18, 2); // DECIMAL(18,2) [not null]

            // Khóa ngoại liên kết tới bảng sizes
            $table->foreign('size_id')
                  ->references('size_id')
                  ->on('sizes')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng products
            $table->foreign('product_id')
                  ->references('product_id')
                  ->on('products')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_sizes');
    }
};
