<?php

namespace Tests\Feature\Admin;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAuthorizationAndDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private Account $admin;

    private Account $customer;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('orders')->delete();
        $this->seed(DatabaseSeeder::class);
        $this->admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
    }

    public function test_unauthenticated_and_non_admin_users_cannot_access_admin_endpoints(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/admin/employees')->assertUnauthorized();
        $this->getJson('/api/admin/banners')->assertUnauthorized();

        Sanctum::actingAs($this->customer);
        $this->getJson('/api/admin/dashboard')->assertForbidden();
        $this->getJson('/api/admin/orders')->assertForbidden();
        $this->getJson('/api/admin/employees')->assertForbidden();
        $this->getJson('/api/admin/banners')->assertForbidden();
        $this->getJson('/api/admin/products')->assertForbidden();

        $shipper = Account::create([
            'role_id' => 3,
            'username' => 'shipper_guard',
            'email' => 'shipper.guard@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);

        Sanctum::actingAs($shipper);
        $this->getJson('/api/admin/dashboard')->assertForbidden();
        $this->getJson('/api/admin/employees')->assertForbidden();
    }

    public function test_dashboard_overview_aggregates_revenue_orders_ratings_payments_and_queue(): void
    {
        Sanctum::actingAs($this->admin);

        // Today: 1 completed order ($50.00, rating 5, COD), 1 preparing order ($30.00, unrated, Banking), 1 canceled order ($99.00, excluded from revenue)
        $completedId = $this->createOrderWithStatus(1, 50.00, 5, 4, now()->setTime(10, 15));
        $preparingId = $this->createOrderWithStatus(2, 30.00, 0, 2, now()->setTime(14, 30));
        $this->createOrderWithStatus(1, 99.00, 0, 5, now()->setTime(16, 00));

        // Yesterday: 1 completed order ($40.00) => today revenue ($80.00) vs yesterday ($40.00) = +100.0%
        $this->createOrderWithStatus(1, 40.00, 4, 4, now()->subDay()->setTime(12, 00));

        // Add order detail so top_menu_items also exercises sales aggregation
        DB::table('order_details')->insert([
            'order_id' => $completedId,
            'product_size_id' => 1,
            'combo_id' => null,
            'quantity' => 3,
            'unit_price' => 8.99,
            'total' => 26.97,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->getJson('/api/admin/dashboard?timeframe=today');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response
            ->assertOk()
            ->assertJsonPath('data.timeframe', 'today')
            ->assertJsonPath('data.label', 'Today')
            ->assertJsonPath('data.kpi.revenue', 80)
            ->assertJsonPath('data.kpi.revenue_formatted', '$80.00')
            ->assertJsonPath('data.kpi.revenue_trend', '+100.0%')
            ->assertJsonPath('data.kpi.orders_count', 3)
            ->assertJsonPath('data.kpi.avg_rating', 5)
            ->assertJsonPath('data.kpi.rated_orders_count', 1)
            ->assertJsonPath('data.status_summary.Completed', 2)
            ->assertJsonPath('data.status_summary.Preparing', 1)
            ->assertJsonPath('data.status_summary.Canceled', 1)
            ->assertJsonCount(6, 'data.daily')
            ->assertJsonStructure([
                'data' => [
                    'kpi' => [
                        'revenue',
                        'revenue_formatted',
                        'revenue_trend',
                        'orders_count',
                        'orders_trend',
                        'active_orders_count',
                        'customers_count',
                        'customers_trend',
                        'avg_rating',
                        'avg_rating_formatted',
                        'rating_subtext',
                    ],
                    'daily' => [['label', 'revenue', 'orders']],
                    'payment_breakdown' => [['payment_id', 'name', 'share', 'count', 'revenue', 'color']],
                    'top_menu_items' => [['id', 'type', 'item_id', 'name', 'price', 'reviews', 'rating', 'badge']],
                    'status_summary' => ['Completed', 'Delivering', 'Preparing', 'Pending', 'Canceled'],
                ],
            ]);

        $this->assertLessThanOrEqual(10, $queryCount, "Dashboard executed {$queryCount} queries, expected <= 10.");

        // Week and Month timeframes return expected bucket counts
        $this->getJson('/api/admin/dashboard?timeframe=week')
            ->assertOk()
            ->assertJsonPath('data.label', 'Last 7 Days')
            ->assertJsonCount(7, 'data.daily');

        $this->getJson('/api/admin/dashboard?timeframe=month')
            ->assertOk()
            ->assertJsonPath('data.label', 'Last 30 Days')
            ->assertJsonCount(4, 'data.daily');

        $this->assertGreaterThan(0, $preparingId);
    }

    private function createOrderWithStatus(int $paymentId, float $total, int $rating, int $statusId, \DateTimeInterface $createdAt): int
    {
        $orderId = DB::table('orders')->insertGetId([
            'payment_id' => $paymentId,
            'account_id' => $this->customer->account_id,
            'delivery_id' => null,
            'total' => $total,
            'earned_point' => (int) floor($total * 10),
            'used_point' => 0,
            'customer_note' => null,
            'receiver_name' => 'Test Receiver',
            'phone_number' => '0901234567',
            'full_address' => '123 Test St, HCMC',
            'cancel_reason' => null,
            'rating' => $rating,
            'created_at' => $createdAt,
        ]);

        DB::table('order_statuses')->insert([
            'status_id' => $statusId,
            'order_id' => $orderId,
            'created_at' => $createdAt,
        ]);

        return $orderId;
    }
}
