<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Recalculate product, combo, and banner review counts/ratings strictly from real COMPLETED rated orders.
     */
    public function up(): void
    {
        $completedStatusId = DB::table('statuses')
            ->whereRaw('UPPER(status_name) = ?', ['COMPLETED'])
            ->value('status_id');

        // Reset all review aggregates to 0 first so no fake/unbacked ratings remain
        DB::table('products')->update([
            'review_count' => 0,
            'total_rating' => 0,
        ]);

        DB::table('combos')->update([
            'review_count' => 0,
            'total_rating' => 0,
        ]);

        DB::table('banners')->update([
            'review_count' => 0,
            'total_rating' => 0,
        ]);

        if ($completedStatusId === null) {
            return;
        }

        // 1. Sync products from real COMPLETED rated orders
        $productRatings = DB::table('order_details as od')
            ->join('product_sizes as ps', 'ps.product_size_id', '=', 'od.product_size_id')
            ->join('orders as o', 'o.order_id', '=', 'od.order_id')
            ->whereBetween('o.rating', [1, 5])
            ->whereExists(static function ($sub) use ($completedStatusId): void {
                $sub->select(DB::raw(1))
                    ->from('order_statuses as os_latest')
                    ->whereColumn('os_latest.order_id', 'o.order_id')
                    ->where('os_latest.status_id', $completedStatusId)
                    ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
            })
            ->select('ps.product_id', 'o.order_id', 'o.rating')
            ->distinct()
            ->get()
            ->groupBy('product_id');

        foreach ($productRatings as $productId => $rows) {
            $reviewCount = $rows->count();
            $totalRating = (int) $rows->sum('rating');

            DB::table('products')
                ->where('product_id', (int) $productId)
                ->update([
                    'review_count' => $reviewCount,
                    'total_rating' => $totalRating,
                ]);

            DB::table('banners')
                ->where('source_type', 'PRODUCT')
                ->where('product_id', (int) $productId)
                ->update([
                    'review_count' => $reviewCount,
                    'total_rating' => $totalRating,
                ]);
        }

        // 2. Sync combos from real COMPLETED rated orders
        $comboRatings = DB::table('order_details as od')
            ->join('orders as o', 'o.order_id', '=', 'od.order_id')
            ->whereNotNull('od.combo_id')
            ->whereBetween('o.rating', [1, 5])
            ->whereExists(static function ($sub) use ($completedStatusId): void {
                $sub->select(DB::raw(1))
                    ->from('order_statuses as os_latest')
                    ->whereColumn('os_latest.order_id', 'o.order_id')
                    ->where('os_latest.status_id', $completedStatusId)
                    ->whereRaw('os_latest.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = o.order_id)');
            })
            ->select('od.combo_id', 'o.order_id', 'o.rating')
            ->distinct()
            ->get()
            ->groupBy('combo_id');

        foreach ($comboRatings as $comboId => $rows) {
            $reviewCount = $rows->count();
            $totalRating = (int) $rows->sum('rating');

            DB::table('combos')
                ->where('combo_id', (int) $comboId)
                ->update([
                    'review_count' => $reviewCount,
                    'total_rating' => $totalRating,
                ]);

            DB::table('banners')
                ->where('source_type', 'COMBO')
                ->where('combo_id', (int) $comboId)
                ->update([
                    'review_count' => $reviewCount,
                    'total_rating' => $totalRating,
                ]);
        }
    }

    public function down(): void
    {
        // Data sync migration; no destructive rollback needed.
    }
};
