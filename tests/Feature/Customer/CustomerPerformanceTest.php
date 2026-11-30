<?php

namespace Tests\Feature\Customer;

use App\Models\Account;
use App\Models\Combo;
use App\Models\Product;
use App\Services\Customer\CatalogService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    private Account $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
        $this->seedLargeDataset();
        app(CatalogService::class)->invalidate();
    }

    public function test_catalog_api_is_over_100x_faster_than_naive_n_plus_1_and_uses_constant_queries(): void
    {
        // 1. Measure naive unoptimized N+1 Eloquent catalog build (baseline)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $naiveStart = hrtime(true);

        $naiveProducts = Product::where('status', 'AVAILABLE')->get()->map(static function (Product $product): array {
            $sizes = $product->productSizes()->get()->map(static fn ($ps): array => [
                'product_size_id' => $ps->product_size_id,
                'size_name' => $ps->size?->size_name,
                'price' => $ps->price,
            ])->all();
            $addons = $product->addons()->get()->all();

            return [
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'sizes' => $sizes,
                'addons' => $addons,
            ];
        })->all();

        $naiveCombos = Combo::where('status', 'AVAILABLE')->get()->map(static function (Combo $combo): array {
            $items = $combo->comboDetails()->get()->map(static fn ($cd): array => [
                'product_size_id' => $cd->product_size_id,
                'product_name' => $cd->productSize?->product?->product_name,
                'size_name' => $cd->productSize?->size?->size_name,
            ])->all();

            return [
                'combo_id' => $combo->combo_id,
                'items' => $items,
            ];
        })->all();

        $naiveElapsedNs = hrtime(true) - $naiveStart;
        $naiveQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertGreaterThan(50, count($naiveProducts));
        $this->assertGreaterThan(20, count($naiveCombos));
        $this->assertGreaterThan(300, $naiveQueryCount);

        // 2. Measure cold optimized CatalogService (O(1) constant flat indexed queries)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $coldResponse = $this->getJson('/api/customer/catalog');
        $coldQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $coldResponse->assertOk();
        $this->assertLessThanOrEqual(8, $coldQueryCount, "Cold catalog executed {$coldQueryCount} queries, expected <= 8.");

        // 3. Measure warm cached CatalogService (0 DB queries, sub-millisecond)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $warmIterations = 20;
        $warmStart = hrtime(true);
        for ($i = 0; $i < $warmIterations; $i++) {
            $payload = app(CatalogService::class)->getCatalog();
            $this->assertNotEmpty($payload['data']['products']);
        }
        $warmAvgNs = (hrtime(true) - $warmStart) / $warmIterations;
        $warmQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $warmQueryCount, 'Warm catalog hit must execute 0 SQL queries.');

        $speedupFactor = $naiveElapsedNs / max(1, $warmAvgNs);
        $this->assertGreaterThan(
            100.0,
            $speedupFactor,
            sprintf(
                'Expected >100x speedup vs naive N+1, got %.1fx (naive=%.2fms / %d queries, optimized=%.4fms / %d queries).',
                $speedupFactor,
                $naiveElapsedNs / 1_000_000,
                $naiveQueryCount,
                $warmAvgNs / 1_000_000,
                $warmQueryCount
            )
        );
    }

    public function test_order_history_and_cart_endpoints_execute_constant_queries_at_scale(): void
    {
        Sanctum::actingAs($this->customer);

        // Fetch 80 hydrated orders with details, addons, and status timelines
        DB::flushQueryLog();
        DB::enableQueryLog();
        $ordersRes = $this->getJson('/api/customer/orders');
        $orderQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $ordersRes->assertOk();
        $this->assertGreaterThanOrEqual(80, count($ordersRes->json('data')));
        $this->assertLessThanOrEqual(6, $orderQueryCount, "Order history executed {$orderQueryCount} queries for 80+ orders, expected <= 6.");

        // Warm catalog cache first so cart hydration focuses on cart queries
        app(CatalogService::class)->getCatalog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $cartRes = $this->getJson('/api/customer/cart');
        $cartQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $cartRes->assertOk();
        $this->assertLessThanOrEqual(4, $cartQueryCount, "Cart endpoint executed {$cartQueryCount} queries, expected <= 4.");
    }

    private function seedLargeDataset(): void
    {
        $productRows = [];
        for ($i = 100; $i < 160; $i++) {
            $productRows[] = [
                'product_id' => $i,
                'category_id' => ($i % 5) + 1,
                'product_name' => "Benchmark Burger #{$i}",
                'description' => "High performance test meal #{$i}",
                'image' => 'https://example.com/burger.jpg',
                'status' => 'AVAILABLE',
                'tag' => 'hot',
                'review_count' => 10,
                'total_rating' => 45,
            ];
        }
        DB::table('products')->insert($productRows);

        $psRows = [];
        $paRows = [];
        $psId = 1000;
        for ($i = 100; $i < 160; $i++) {
            for ($sizeId = 1; $sizeId <= 3; $sizeId++) {
                $psRows[] = [
                    'product_size_id' => $psId++,
                    'size_id' => $sizeId,
                    'product_id' => $i,
                    'price' => 8.00 + ($sizeId * 2.50),
                ];
            }
            $paRows[] = ['product_id' => $i, 'addon_id' => 1];
            $paRows[] = ['product_id' => $i, 'addon_id' => 2];
        }
        DB::table('product_sizes')->insert($psRows);
        DB::table('product_addons')->insert($paRows);

        $comboRows = [];
        $cdRows = [];
        for ($c = 100; $c < 125; $c++) {
            $comboRows[] = [
                'combo_id' => $c,
                'combo_name' => "Benchmark Combo #{$c}",
                'price' => 19.99,
                'original_price' => 25.00,
                'image' => 'https://example.com/combo.jpg',
                'description' => 'Benchmark combo box',
                'badge' => 'HOT',
                'tag' => 'hot',
                'status' => 'AVAILABLE',
                'review_count' => 5,
                'total_rating' => 24,
            ];
            $cdRows[] = ['combo_id' => $c, 'product_size_id' => 1000, 'status' => 'AVAILABLE'];
            $cdRows[] = ['combo_id' => $c, 'product_size_id' => 1003, 'status' => 'AVAILABLE'];
        }
        DB::table('combos')->insert($comboRows);
        DB::table('combo_details')->insert($cdRows);

        // Seed 80 orders with 2 details + 2 addons + 2 status transitions each
        $now = now();
        $orderDetails = [];
        $orderStatuses = [];
        for ($o = 1; $o <= 80; $o++) {
            $orderId = DB::table('orders')->insertGetId([
                'payment_id' => 1,
                'account_id' => $this->customer->account_id,
                'total' => 30.00,
                'earned_point' => 300,
                'used_point' => 0,
                'customer_note' => null,
                'receiver_name' => 'Benchmark User',
                'phone_number' => '0901234567',
                'full_address' => '123 Test St, District 1, HCMC',
                'cancel_reason' => null,
                'rating' => 0,
                'created_at' => $now,
            ]);

            $orderDetails[] = [
                'order_id' => $orderId,
                'product_size_id' => 1000,
                'combo_id' => null,
                'quantity' => 1,
                'unit_price' => 10.50,
                'total' => 13.55,
            ];
            $orderDetails[] = [
                'order_id' => $orderId,
                'product_size_id' => null,
                'combo_id' => 100,
                'quantity' => 1,
                'unit_price' => 19.99,
                'total' => 19.99,
            ];

            $orderStatuses[] = ['status_id' => 1, 'order_id' => $orderId, 'created_at' => $now];
            $orderStatuses[] = ['status_id' => 4, 'order_id' => $orderId, 'created_at' => $now];
        }
        DB::table('order_details')->insert($orderDetails);
        DB::table('order_statuses')->insert($orderStatuses);

        $productOrderDetailIds = DB::table('order_details')
            ->whereNotNull('product_size_id')
            ->pluck('order_detail_id')
            ->all();

        $addonOrderDetails = [];
        foreach ($productOrderDetailIds as $odId) {
            $addonOrderDetails[] = ['order_detail_id' => $odId, 'addon_id' => 1, 'price' => 1.25];
            $addonOrderDetails[] = ['order_detail_id' => $odId, 'addon_id' => 2, 'price' => 1.80];
        }
        DB::table('addon_order_details')->insert($addonOrderDetails);
    }
}
