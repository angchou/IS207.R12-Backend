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
        Schema::create('add_ons', function (Blueprint $table) {
            $table->id('addon_id'); // INT [pk]
            $table->unsignedBigInteger('category_id')->nullable(); // INT [nullable]
            $table->string('addon_name')->unique(); // VARCHAR(255) [unique, not null]
            $table->decimal('price', 18, 2); // DECIMAL(18,2) [not null]
            $table->string('image')->nullable(); // VARCHAR(255)
            $table->string('description')->nullable(); // VARCHAR(255)

            // Khóa ngoại liên kết tới bảng addon_categories
            $table->foreign('category_id')
                  ->references('category_id')
                  ->on('addon_categories')
                  ->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('add_ons');
    }
};
