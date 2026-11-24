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
        Schema::create('shipping_infos', function (Blueprint $table) {
            $table->id('info_id'); // INT [pk]
            $table->unsignedBigInteger('account_id'); // INT [not null]
            $table->string('receiver_name'); // VARCHAR(255) [not null]
            $table->string('phone_number', 10); // VARCHAR(10) [not null]
            $table->string('city'); // VARCHAR(255) [not null]
            $table->string('district'); // VARCHAR(255) [not null]
            $table->string('address'); // VARCHAR(255) [not null]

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
        Schema::dropIfExists('shipping_infos');
    }
};
