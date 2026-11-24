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
        Schema::create('products', function (Blueprint $table) {
            $table->id('product_id'); // INT [pk]
            $table->unsignedBigInteger('category_id'); // INT [not null]
            $table->string('product_name')->unique(); // VARCHAR(255) [unique, not null]
            $table->string('image', 4000)->nullable(); // VARCHAR(4000)
            $table->string('description')->nullable(); // VARCHAR(255)

            $table->enum('status', ['AVAILABLE', 'UNAVAILABLE'])->default('UNAVAILABLE');

            $table->string('tag'); // VARCHAR(255) [not null]
            $table->integer('review_count')->default(0); // INT [not null, default: 0]
            $table->integer('total_rating')->default(0); // INT [not null, default: 0]
            $table->timestamp('created_at')->useCurrent(); // TIMESTAMP [not null]

            // Khóa ngoại liên kết tới bảng product_categories
            $table->foreign('category_id')
                  ->references('category_id')
                  ->on('product_categories')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
