<?php

namespace App\Services\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Palette CSS variables aligned with AdminRevenueChart.jsx.
     *
     * @var array<int, string>
     */
    private const PAYMENT_COLORS = [
        'var(--btn-primary-default)',
        'var(--btn-secondary-default)',
        'var(--btn-accent-default)',
        'var(--status-info)',
    ];

    /**
     * Build Admin Dashboard overview metrics, chart series, payment breakdown,
     * top-selling items, and live order queue in constant O(1) SQL queries.
     *
     * @return array<string, mixed>
     */
    public function getOverview(string $timeframe = 'today'): array
    {
        $normalizedTimeframe = in_array($timeframe, ['today', 'week', 'month'], true)
            ? $timeframe
            : 'today';

        $now = CarbonImmutable::now();
        [$label, $start, $end, $prevStart, $prevEnd] = $this->resolveWindow($normalizedTimeframe, $now);

        // 1. Fetch orders in [prevStart, end] in a single indexed range scan
        $windowOrders = DB::table('orders')
            ->select('order_id', 'payment_id', 'total', 'rating', 'created_at')
            ->whereBetween('created_at', [$prevStart->toDateTimeString(), $end->toDateTimeString()])
            ->orderBy('order_id')
            ->get();

        $windowOrderIds = $windowOrders
            ->pluck('order_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // 2. Resolve latest status for every order in the comparison window (1 query)
        $latestStatusByOrder = $this->fetchLatestStatusesForOrders($windowOrderIds);

        $currentRevenue = 0.0;
        $previousRevenue = 0.0;
        $currentOrdersCount = 0;
        $previousOrdersCount = 0;
        $ratedOrdersCount = 0;
        $ratingSum = 0;

        $paymentCounts = [];
        $paymentRevenues = [];
        $buckets = $this->initializeBuckets($normalizedTimeframe, $start);

        foreach ($windowOrders as $order) {
            $orderId = (int) $order->order_id;
            $createdAt = CarbonImmutable::parse((string) $order->created_at);
            $rawStatus = $latestStatusByOrder[$orderId] ?? 'PENDING';
            $isCanceled = OrderStatusMapper::isCanceled($rawStatus);
            $total = (float) $order->total;

            if ($createdAt->greaterThanOrEqualTo($start)) {
                $currentOrdersCount++;
                if (! $isCanceled) {
                    $currentRevenue += $total;
                }

                $rating = (int) $order->rating;
                if ($rating > 0) {
                    $ratedOrdersCount++;
                    $ratingSum += $rating;
                }

                $paymentId = (int) $order->payment_id;
                $paymentCounts[$paymentId] = ($paymentCounts[$paymentId] ?? 0) + 1;
                if (! $isCanceled) {
                    $paymentRevenues[$paymentId] = ($paymentRevenues[$paymentId] ?? 0.0) + $total;
                }

                $bucketKey = $this->resolveBucketKey($normalizedTimeframe, $start, $createdAt);
                if (isset($buckets[$bucketKey])) {
                    $buckets[$bucketKey]['orders']++;
                    if (! $isCanceled) {
                        $buckets[$bucketKey]['revenue'] = round($buckets[$bucketKey]['revenue'] + $total, 2);
                    }
                }
            } elseif ($createdAt->lessThanOrEqualTo($prevEnd)) {
                $previousOrdersCount++;
                if (! $isCanceled) {
                    $previousRevenue += $total;
                }
            }
        }

        $currentRevenue = round($currentRevenue, 2);
        $previousRevenue = round($previousRevenue, 2);
        $avgRating = $ratedOrdersCount > 0 ? round($ratingSum / $ratedOrdersCount, 2) : 0.0;

        // 3. Payment methods breakdown (1 query)
        $paymentMethods = DB::table('payment_methods')
            ->select('payment_id', 'payment_name')
            ->orderBy('payment_id')
            ->get();

        $paymentBreakdown = [];
        foreach ($paymentMethods as $idx => $pm) {
            $pmId = (int) $pm->payment_id;
            $count = $paymentCounts[$pmId] ?? 0;
            $share = $currentOrdersCount > 0
                ? (int) round(($count / $currentOrdersCount) * 100)
                : 0;

            $paymentBreakdown[] = [
                'payment_id' => $pmId,
                'name' => (string) $pm->payment_name,
                'share' => $share,
                'count' => $count,
                'revenue' => round($paymentRevenues[$pmId] ?? 0.0, 2),
                'color' => self::PAYMENT_COLORS[$idx % count(self::PAYMENT_COLORS)],
            ];
        }

        // 4. Customer totals & new customers in selected period (1 query)
        $customerRoleId = $this->resolveCustomerRoleId();
        $customerStats = DB::table('accounts')
            ->where('role_id', $customerRoleId)
            ->selectRaw('COUNT(*) as total_customers')
            ->selectRaw(
                'SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN 1 ELSE 0 END) as new_customers',
                [$start->toDateTimeString(), $end->toDateTimeString()]
            )
            ->first();

        $totalCustomers = (int) ($customerStats->total_customers ?? 0);
        $newCustomers = (int) ($customerStats->new_customers ?? 0);

        // 5. Global live order queue counts grouped by latest status (1 query)
        $statusSummary = $this->buildLiveOrderStatusSummary();

        // 6. Top selling menu items (top 1 combo + top 3 products)
        $topMenuItems = $this->buildTopMenuItems();

        [$revenueTrend, $revenueTrendUp] = $this->formatPercentTrend($currentRevenue, $previousRevenue);
        [$ordersTrend, $ordersTrendUp] = $this->formatPercentTrend((float) $currentOrdersCount, (float) $previousOrdersCount);

        return [
            'timeframe' => $normalizedTimeframe,
            'label' => $label,
            'kpi' => [
                'revenue' => $currentRevenue,
                'revenue_formatted' => '$'.number_format($currentRevenue, 2),
                'revenue_trend' => $revenueTrend,
                'revenue_trend_up' => $revenueTrendUp,
                'orders_count' => $currentOrdersCount,
                'orders_trend' => $ordersTrend,
                'orders_trend_up' => $ordersTrendUp,
                'active_orders_count' => $statusSummary['Preparing'] + $statusSummary['Delivering'],
                'customers_count' => $totalCustomers,
                'new_customers_count' => $newCustomers,
                'customers_trend' => "+{$newCustomers} new",
                'avg_rating' => $avgRating,
                'avg_rating_formatted' => number_format($avgRating, 2).' / 5.0',
                'rated_orders_count' => $ratedOrdersCount,
                'rating_subtext' => "From {$ratedOrdersCount} rated orders",
            ],
            'daily' => array_values($buckets),
            'payment_breakdown' => $paymentBreakdown,
            'top_menu_items' => $topMenuItems,
            'status_summary' => $statusSummary,
        ];
    }

    /**
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable, 4: CarbonImmutable}
     */
    private function resolveWindow(string $timeframe, CarbonImmutable $now): array
    {
        if ($timeframe === 'week') {
            $start = $now->subDays(6)->startOfDay();
            $end = $now->endOfDay();

            return ['Last 7 Days', $start, $end, $start->subDays(7), $start->subSecond()];
        }

        if ($timeframe === 'month') {
            $start = $now->subDays(29)->startOfDay();
            $end = $now->endOfDay();

            return ['Last 30 Days', $start, $end, $start->subDays(30), $start->subSecond()];
        }

        $start = $now->startOfDay();
        $end = $now->endOfDay();

        return ['Today', $start, $end, $start->subDay(), $start->subSecond()];
    }

    /**
     * @return array<string, array{label: string, revenue: float, orders: int}>
     */
    private function initializeBuckets(string $timeframe, CarbonImmutable $start): array
    {
        $buckets = [];

        if ($timeframe === 'today') {
            foreach ([0, 4, 8, 12, 16, 20] as $hour) {
                $key = sprintf('%02d:00', $hour);
                $buckets[$key] = [
                    'label' => $key,
                    'revenue' => 0.0,
                    'orders' => 0,
                ];
            }

            return $buckets;
        }

        if ($timeframe === 'week') {
            for ($day = 0; $day < 7; $day++) {
                $date = $start->addDays($day);
                $key = $date->format('Y-m-d');
                $buckets[$key] = [
                    'label' => $date->format('D'),
                    'revenue' => 0.0,
                    'orders' => 0,
                ];
            }

            return $buckets;
        }

        for ($wk = 1; $wk <= 4; $wk++) {
            $key = "wk-{$wk}";
            $buckets[$key] = [
                'label' => "Wk {$wk}",
                'revenue' => 0.0,
                'orders' => 0,
            ];
        }

        return $buckets;
    }

    private function resolveBucketKey(string $timeframe, CarbonImmutable $start, CarbonImmutable $createdAt): string
    {
        if ($timeframe === 'today') {
            $slot = (int) floor($createdAt->hour / 4) * 4;

            return sprintf('%02d:00', $slot);
        }

        if ($timeframe === 'week') {
            return $createdAt->format('Y-m-d');
        }

        $diffDays = max(0, (int) $start->diffInDays($createdAt, false));
        $weekIndex = min(4, (int) floor($diffDays / 8) + 1);

        return "wk-{$weekIndex}";
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return array<int, string>
     */
    private function fetchLatestStatusesForOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $rows = DB::table('order_statuses as os')
            ->join('statuses as s', 's.status_id', '=', 'os.status_id')
            ->select('os.order_id', 's.status_name')
            ->whereIn('os.order_id', $orderIds)
            ->whereRaw('os.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = os.order_id)')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->order_id] = (string) $row->status_name;
        }

        return $map;
    }

    /**
     * @return array{Completed: int, Delivering: int, Preparing: int, Pending: int, Canceled: int}
     */
    private function buildLiveOrderStatusSummary(): array
    {
        $summary = [
            'Completed' => 0,
            'Delivering' => 0,
            'Preparing' => 0,
            'Pending' => 0,
            'Canceled' => 0,
        ];

        $rows = DB::table('order_statuses as os')
            ->join('statuses as s', 's.status_id', '=', 'os.status_id')
            ->select('s.status_name', DB::raw('COUNT(*) as total_count'))
            ->whereRaw('os.order_status_id = (SELECT MAX(os2.order_status_id) FROM order_statuses os2 WHERE os2.order_id = os.order_id)')
            ->groupBy('s.status_name')
            ->get();

        foreach ($rows as $row) {
            $display = OrderStatusMapper::toDisplayStatus((string) $row->status_name);
            if (isset($summary[$display])) {
                $summary[$display] += (int) $row->total_count;
            }
        }

        return $summary;
    }

    /**
     * Return top 1 featured combo + top 3 products ranked by sold quantity then review_count.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildTopMenuItems(): array
    {
        $productSalesSub = DB::table('order_details as od')
            ->join('product_sizes as ps', 'ps.product_size_id', '=', 'od.product_size_id')
            ->select('ps.product_id', DB::raw('SUM(od.quantity) as sold_qty'))
            ->groupBy('ps.product_id');

        $minPriceSub = DB::table('product_sizes')
            ->select('product_id', DB::raw('MIN(price) as min_price'))
            ->groupBy('product_id');

        $topProducts = DB::table('products as p')
            ->leftJoinSub($productSalesSub, 'psales', 'psales.product_id', '=', 'p.product_id')
            ->leftJoinSub($minPriceSub, 'mprice', 'mprice.product_id', '=', 'p.product_id')
            ->select(
                'p.product_id',
                'p.product_name',
                'p.image',
                'p.review_count',
                'p.total_rating',
                DB::raw('COALESCE(mprice.min_price, 0) as min_price'),
                DB::raw('COALESCE(psales.sold_qty, 0) as sold_qty')
            )
            ->orderByDesc('sold_qty')
            ->orderByDesc('p.review_count')
            ->orderBy('p.product_id')
            ->limit(3)
            ->get();

        $comboSalesSub = DB::table('order_details')
            ->whereNotNull('combo_id')
            ->select('combo_id', DB::raw('SUM(quantity) as sold_qty'))
            ->groupBy('combo_id');

        $topCombo = DB::table('combos as c')
            ->leftJoinSub($comboSalesSub, 'csales', 'csales.combo_id', '=', 'c.combo_id')
            ->select(
                'c.combo_id',
                'c.combo_name',
                'c.image',
                'c.price',
                'c.badge',
                'c.review_count',
                'c.total_rating',
                DB::raw('COALESCE(csales.sold_qty, 0) as sold_qty')
            )
            ->orderByDesc('sold_qty')
            ->orderByDesc('c.review_count')
            ->orderBy('c.combo_id')
            ->first();

        $items = [];

        if ($topCombo !== null) {
            $reviewCount = (int) $topCombo->review_count;
            $rating = $reviewCount > 0 ? round(((int) $topCombo->total_rating) / $reviewCount, 1) : 0.0;

            $items[] = [
                'id' => 'c-'.$topCombo->combo_id,
                'type' => 'combo',
                'item_id' => (int) $topCombo->combo_id,
                'name' => (string) $topCombo->combo_name,
                'image' => $topCombo->image !== null ? (string) $topCombo->image : null,
                'price' => round((float) $topCombo->price, 2),
                'reviews' => $reviewCount,
                'rating' => $rating,
                'badge' => (string) $topCombo->badge,
                'sold_quantity' => (int) $topCombo->sold_qty,
            ];
        }

        foreach ($topProducts as $product) {
            $reviewCount = (int) $product->review_count;
            $rating = $reviewCount > 0 ? round(((int) $product->total_rating) / $reviewCount, 1) : 0.0;

            $items[] = [
                'id' => 'p-'.$product->product_id,
                'type' => 'product',
                'item_id' => (int) $product->product_id,
                'name' => (string) $product->product_name,
                'image' => $product->image !== null ? (string) $product->image : null,
                'price' => round((float) $product->min_price, 2),
                'reviews' => $reviewCount,
                'rating' => $rating,
                'badge' => 'Menu',
                'sold_quantity' => (int) $product->sold_qty,
            ];
        }

        return $items;
    }

    private function resolveCustomerRoleId(): int
    {
        $roleId = DB::table('roles')
            ->whereRaw('LOWER(role_name) = ?', ['customer'])
            ->value('role_id');

        return $roleId !== null ? (int) $roleId : 1;
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function formatPercentTrend(float $current, float $previous): array
    {
        if ($previous <= 0.0) {
            if ($current <= 0.0) {
                return ['0.0%', true];
            }

            return ['+100.0%', true];
        }

        $delta = (($current - $previous) / $previous) * 100;
        $sign = $delta >= 0 ? '+' : '';

        return [sprintf('%s%.1f%%', $sign, $delta), $delta >= 0];
    }
}
