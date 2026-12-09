<?php

use App\Services\Customer\CatalogService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('payment_methods')) {
            return;
        }

        // Ensure MoMo Wallet (payment_id = 3) exists before reassigning historical orders
        if (! DB::table('payment_methods')->where('payment_id', 3)->exists()) {
            DB::table('payment_methods')->insertOrIgnore([
                'payment_id' => 3,
                'payment_name' => 'MoMo Wallet',
            ]);
        }

        $momoId = (int) (DB::table('payment_methods')
            ->whereRaw('LOWER(payment_name) LIKE ?', ['%momo%'])
            ->value('payment_id') ?: 3);

        $bankingIds = DB::table('payment_methods')
            ->where(static function ($query): void {
                $query->where('payment_id', 2)
                    ->orWhereRaw('LOWER(payment_name) LIKE ?', ['%bank%'])
                    ->orWhereRaw('LOWER(payment_name) LIKE ?', ['%vietqr%']);
            })
            ->where('payment_id', '!=', $momoId)
            ->pluck('payment_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($bankingIds !== []) {
            if (Schema::hasTable('payment_transactions')) {
                DB::table('payment_transactions')
                    ->whereIn('payment_id', $bankingIds)
                    ->update([
                        'payment_id' => $momoId,
                        'provider' => 'momo',
                    ]);
            }

            if (Schema::hasTable('orders')) {
                DB::table('orders')
                    ->whereIn('payment_id', $bankingIds)
                    ->update(['payment_id' => $momoId]);
            }

            DB::table('payment_methods')
                ->whereIn('payment_id', $bankingIds)
                ->delete();
        }

        try {
            app(CatalogService::class)->invalidate();
        } catch (Throwable) {
            // Ignore cache driver issues during CLI bootstrap
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('payment_methods')) {
            DB::table('payment_methods')->insertOrIgnore([
                'payment_id' => 2,
                'payment_name' => 'Banking',
            ]);
        }
    }
};
