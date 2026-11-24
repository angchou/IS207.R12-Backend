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
        Schema::create('accounts', function (Blueprint $table) {
            $table->id('account_id'); // INT [pk]
            $table->unsignedBigInteger('role_id'); // INT [not null]
            $table->string('username'); // VARCHAR(255) [not null]
            $table->string('email')->unique(); // VARCHAR(255) [not null, unique]
            $table->string('password'); // VARCHAR(255) [not null]
            $table->integer('point')->default(0); // INT [not null, default: 0]
            $table->timestamp('created_at')->useCurrent(); // TIMESTAMP [not null]

            // Khóa ngoại liên kết tới bảng roles
            $table->foreign('role_id')
                  ->references('role_id')
                  ->on('roles')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
