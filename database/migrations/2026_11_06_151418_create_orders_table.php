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
        Schema::create('orders', function (Blueprint $table) {
            $table->id('order_id'); // INT [pk]
            $table->unsignedBigInteger('payment_id'); // INT [not null]
            $table->unsignedBigInteger('account_id'); // INT [not null]
            $table->decimal('total', 18, 2); // DECIMAL(18,2) [not null]
            $table->integer('earned_point'); // INT [not null]
            $table->integer('used_point'); // INT [not null]
            $table->string('customer_note')->nullable(); // VARCHAR(255)
            $table->string('receiver_name'); // VARCHAR(255) [not null]
            $table->string('phone_number', 10); // VARCHAR(10) [not null]
            $table->string('full_address', 1000); // VARCHAR(1000) [not null]
            $table->string('cancel_reason')->nullable(); // VARCHAR(255)
            $table->integer('rating')->default(0); // INT [default: 0]
            $table->timestamp('created_at')->useCurrent(); // TIMESTAMP [not null]

            // Khóa ngoại liên kết tới bảng payment_methods
            $table->foreign('payment_id')
                  ->references('payment_id')
                  ->on('payment_methods')
                  ->onDelete('cascade');

            // Khóa ngoại liên kết tới bảng accounts
            $table->foreign('account_id')
                  ->references('account_id')
                  ->on('accounts')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
