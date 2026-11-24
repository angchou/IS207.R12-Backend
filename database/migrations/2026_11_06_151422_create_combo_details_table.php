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
        Schema::create('combo_details', function (Blueprint $table) {
            $table->id('combo_detail_id'); // INT [pk]
            $table->unsignedBigInteger('combo_id'); // INT [not null]
            $table->unsignedBigInteger('product_size_id'); // INT [not null]

            $table->enum('status', ['AVAILABLE', 'UNAVAILABLE'])->default('UNAVAILABLE');

            // Khóa ngoại liên kết tới bảng combos
            $table->foreign('combo_id')
                  ->references('combo_id')
                  ->on('combos')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng product_sizes
            $table->foreign('product_size_id')
                  ->references('product_size_id')
                  ->on('product_sizes')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('combo_details');
    }
};
