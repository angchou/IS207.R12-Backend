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
        Schema::create('combos', function (Blueprint $table) {
            $table->id('combo_id'); // INT [pk]
            $table->string('combo_name')->unique(); // VARCHAR(255) [unique, not null]
            $table->decimal('price', 18, 2); // DECIMAL(18, 2) [not null]
            $table->decimal('original_price', 18, 2); // DECIMAL(18, 2) [not null]
            $table->string('image')->nullable(); // VARCHAR(255)
            $table->string('description')->nullable(); // VARCHAR(255)
            $table->string('badge'); // VARCHAR(255) [not null]
            $table->string('tag'); // VARCHAR(255) [not null]
            $table->string('status'); // VARCHAR(255) [not null]
            $table->integer('review_count')->default(0); // INT [not null, default: 0]
            $table->integer('total_rating')->default(0); // INT [not null, default: 0]
            $table->timestamp('created_at')->useCurrent(); // TIMESTAMP [not null]
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('combos');
    }
};
