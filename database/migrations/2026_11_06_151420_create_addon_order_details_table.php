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
        Schema::create('addon_order_details', function (Blueprint $table) {
            $table->id('addon_order_detail_id'); // INT [pk]
            $table->unsignedBigInteger('order_detail_id'); // INT [not null]
            $table->unsignedBigInteger('addon_id'); // INT [not null]
            $table->decimal('price', 18, 2); // DECIMAL(18,2) [not null]

            // Khóa ngoại liên kết tới bảng order_details
            $table->foreign('order_detail_id')
                  ->references('order_detail_id')
                  ->on('order_details')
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
        Schema::dropIfExists('addon_order_details');
    }
};
