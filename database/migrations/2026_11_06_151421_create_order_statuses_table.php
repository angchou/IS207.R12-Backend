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
        Schema::create('order_statuses', function (Blueprint $table) {
            $table->id('order_status_id'); // INT [pk]
            $table->unsignedBigInteger('status_id'); // INT [not null]
            $table->unsignedBigInteger('order_id'); // INT [not null]
            $table->timestamp('created_at')->useCurrent(); // TIMESTAMP [not null]

            // Khóa ngoại liên kết tới bảng statuses
            $table->foreign('status_id')
                  ->references('status_id')
                  ->on('statuses')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng orders
            $table->foreign('order_id')
                  ->references('order_id')
                  ->on('orders')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_statuses');
    }
};
