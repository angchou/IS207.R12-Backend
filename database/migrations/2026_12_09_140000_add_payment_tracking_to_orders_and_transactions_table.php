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
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'payment_status')) {
                $table->string('payment_status', 30)->default('UNPAID')->after('payment_id')->index();
            }
            if (! Schema::hasColumn('orders', 'payment_reference')) {
                $table->string('payment_reference', 100)->nullable()->after('payment_status')->index();
            }
            if (! Schema::hasColumn('orders', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('payment_reference');
            }
        });

        if (! Schema::hasTable('payment_transactions')) {
            Schema::create('payment_transactions', function (Blueprint $table): void {
                $table->id('transaction_id');
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('payment_id');
                $table->string('provider', 30);
                $table->decimal('amount', 18, 2);
                $table->unsignedBigInteger('amount_vnd')->nullable();
                $table->string('status', 30)->default('PENDING');
                $table->boolean('is_demo')->default(false);
                $table->string('provider_trans_id', 120)->nullable()->index();
                $table->string('payment_reference', 100)->nullable()->index();
                $table->text('qr_url')->nullable();
                $table->text('pay_url')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index(['order_id', 'status']);

                $table->foreign('order_id')
                    ->references('order_id')
                    ->on('orders')
                    ->onDelete('cascade');

                $table->foreign('payment_id')
                    ->references('payment_id')
                    ->on('payment_methods')
                    ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');

        Schema::table('orders', function (Blueprint $table): void {
            $columns = array_filter(
                ['payment_status', 'payment_reference', 'paid_at'],
                static fn (string $col): bool => Schema::hasColumn('orders', $col)
            );
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
