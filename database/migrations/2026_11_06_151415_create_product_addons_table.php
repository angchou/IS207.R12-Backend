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
        Schema::create('product_addons', function (Blueprint $table) {
            $table->id('product_addon_id'); // INT [pk]
            $table->unsignedBigInteger('product_id'); // INT [not null]
            $table->unsignedBigInteger('addon_id'); // INT [not null]

            // Khóa ngoại liên kết tới bảng products
            $table->foreign('product_id')
                  ->references('product_id')
                  ->on('products')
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
        Schema::dropIfExists('product_addons');
    }
};
