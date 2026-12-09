<?php

namespace Tests\Feature\Delivery;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeliveryOrderFlowTest extends TestCase
{
    use DatabaseTransactions;

    private Account $admin;

    private Account $customer;

    private Account $shipperOne;

    private Account $shipperTwo;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('orders')->delete();
        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();

        $this->shipperOne = Account::create([
            'role_id' => 3,
            'username' => 'shipper_alpha',
            'email' => 'alpha.shipper@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);

        $this->shipperTwo = Account::create([
            'role_id' => 3,
            'username' => 'shipper_beta',
            'email' => 'beta.shipper@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);
    }

    public function test_delivery_endpoints_enforce_shipper_authentication_and_authorization(): void
    {
        $this->getJson('/api/delivery/orders/pending')->assertUnauthorized();

        Sanctum::actingAs($this->customer);
        $this->getJson('/api/delivery/orders/pending')->assertForbidden();
        $this->getJson('/api/delivery/orders/my-orders')->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/delivery/orders/pending')->assertForbidden();

        Sanctum::actingAs($this->shipperOne);
        $this->getJson('/api/delivery/orders/pending')->assertOk();
        $this->getJson('/api/delivery/orders/my-orders')->assertOk();
    }

    public function test_shipper_lifecycle_accept_conflict_protection_status_transitions_and_cancel_points(): void
    {
        $orderIdOne = $this->seedOrder('Alice Tran', '0901234567', 28.50, 1, null, 0, 285, 1);
        $orderIdTwo = $this->seedOrder('Bob Le', '0907654321', 19.00, 1, null, 100, 190, 3);

        // 1. Shipper 1 sees both unassigned PENDING orders, can filter by payment_id & search
        Sanctum::actingAs($this->shipperOne);
        $this->getJson('/api/delivery/orders/pending')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.pending_pool', 2)
            ->assertJsonPath('summary.total_my_orders', 0);

        $this->getJson('/api/delivery/orders/pending?payment_id=3&search=Bob')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_id', $orderIdTwo);

        // 2. Shipper 1 accepts order 1 atomically
        $this->postJson("/api/delivery/orders/{$orderIdOne}/accept")
            ->assertOk()
            ->assertJsonPath('data.order_id', $orderIdOne)
            ->assertJsonPath('data.delivery_id', $this->shipperOne->account_id)
            ->assertJsonPath('data.current_status', 'ACCEPTED')
            ->assertJsonPath('summary.pending_pool', 1)
            ->assertJsonPath('summary.active', 1);

        // 3. Shipper 2 attempts to accept the same order -> 409 Conflict (no double assignment)
        Sanctum::actingAs($this->shipperTwo);
        $this->postJson("/api/delivery/orders/{$orderIdOne}/accept")
            ->assertStatus(409);

        // Shipper 2 cannot inspect or update Shipper 1's order -> 403 Forbidden
        $this->getJson("/api/delivery/orders/{$orderIdOne}")->assertForbidden();
        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'DELIVERING',
        ])->assertForbidden();

        // 4. Shipper 1 transitions ACCEPTED -> DELIVERING -> COMPLETED
        Sanctum::actingAs($this->shipperOne);

        // Cannot re-apply same status (ACCEPTED -> ACCEPTED)
        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'ACCEPTED',
        ])->assertStatus(422)->assertJsonValidationErrors(['status_name']);

        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'DELIVERING',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', 'DELIVERING');

        // Cannot revert backward from DELIVERING -> ACCEPTED
        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'ACCEPTED',
        ])->assertStatus(422)->assertJsonValidationErrors(['status_name']);

        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'COMPLETED',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', 'COMPLETED')
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.active', 0);

        // 5. Completed order is strictly locked against further status changes
        $this->patchJson("/api/delivery/orders/{$orderIdOne}/status", [
            'status_name' => 'CANCELLED',
            'cancel_reason' => 'Too late',
        ])->assertStatus(422)->assertJsonValidationErrors(['status_name']);

        // 6. Shipper 2 accepts order 2, moves to DELIVERING, and cancels it -> loyalty points restored
        $this->customer->update(['point' => 500]);
        Sanctum::actingAs($this->shipperTwo);
        $this->postJson("/api/delivery/orders/{$orderIdTwo}/accept")->assertOk();
        $this->patchJson("/api/delivery/orders/{$orderIdTwo}/status", [
            'status_name' => 'DELIVERING',
        ])->assertOk()->assertJsonPath('data.current_status', 'DELIVERING');

        $this->patchJson("/api/delivery/orders/{$orderIdTwo}/status", [
            'status_name' => 'CANCELLED',
            'cancel_reason' => 'Customer unreachable after 3 calls',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', 'CANCELLED')
            ->assertJsonPath('data.cancel_reason', 'Customer unreachable after 3 calls');

        // 500 + 100 (used_point refunded) - 190 (earned_point revoked) = 410
        $this->assertSame(410, (int) $this->customer->fresh()->point);

        // Cancelled order is also locked
        $this->patchJson("/api/delivery/orders/{$orderIdTwo}/status", [
            'status_name' => 'DELIVERING',
        ])->assertStatus(422)->assertJsonValidationErrors(['status_name']);

        // Also verify cancelling directly at ACCEPTED is allowed
        $orderIdThree = $this->seedOrder('Carol Vu', '0905554444', 12.00, 1, null, 0, 120, 1);
        $this->postJson("/api/delivery/orders/{$orderIdThree}/accept")->assertOk();
        $this->patchJson("/api/delivery/orders/{$orderIdThree}/status", [
            'status_name' => 'CANCELLED',
            'cancel_reason' => 'Customer requested cancellation',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_status', 'CANCELLED');
    }

    public function test_delivery_pending_orders_uses_constant_queries_without_n_plus_1(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->seedOrder("Customer {$i}", "09000000{$i}", 15.00 + $i, 1, null);
        }

        Sanctum::actingAs($this->shipperOne);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/delivery/orders/pending?per_page=25')
            ->assertOk()
            ->assertJsonCount(25, 'data');

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Constant O(1) batch hydration regardless of 25 orders
        $this->assertLessThanOrEqual(12, $queryCount, "Expected O(1) queries, got {$queryCount}");
    }

    public function test_admin_media_upload_stores_image_and_rejects_invalid_files(): void
    {
        Sanctum::actingAs($this->admin);
        Storage::fake('public');

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('burger.png', (string) $pngBinary);

        $res = $this->postJson('/api/admin/uploads/image', [
            'image' => $file,
            'folder' => 'products',
        ]);

        $res->assertCreated()
            ->assertJsonStructure(['message', 'data' => ['path', 'url']]);

        Storage::disk('public')->assertExists($res->json('data.path'));

        $badFile = UploadedFile::fake()->create('bad.exe', 10, 'application/octet-stream');
        $this->postJson('/api/admin/uploads/image', [
            'image' => $badFile,
        ])->assertStatus(422)->assertJsonValidationErrors(['image']);
    }

    private function seedOrder(
        string $receiverName,
        string $phone,
        float $total,
        int $statusId,
        ?int $deliveryId = null,
        int $usedPoint = 0,
        int $earnedPoint = 100,
        int $paymentId = 1
    ): int {
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'payment_id' => $paymentId,
            'account_id' => $this->customer->account_id,
            'delivery_id' => $deliveryId,
            'total' => $total,
            'earned_point' => $earnedPoint,
            'used_point' => $usedPoint,
            'customer_note' => 'Extra napkins please',
            'receiver_name' => $receiverName,
            'phone_number' => $phone,
            'full_address' => '123 Nguyen Hue, District 1, HCMC',
            'cancel_reason' => null,
            'rating' => 0,
            'created_at' => $now,
        ]);

        DB::table('order_statuses')->insert([
            'status_id' => $statusId,
            'order_id' => $orderId,
            'created_at' => $now,
        ]);

        $productSizeId = (int) DB::table('product_sizes')->value('product_size_id');
        $orderDetailId = DB::table('order_details')->insertGetId([
            'order_id' => $orderId,
            'product_size_id' => $productSizeId,
            'combo_id' => null,
            'quantity' => 1,
            'unit_price' => $total,
            'total' => $total,
        ]);

        $addonId = DB::table('add_ons')->value('addon_id');
        if ($addonId !== null) {
            DB::table('addon_order_details')->insert([
                'order_detail_id' => $orderDetailId,
                'addon_id' => (int) $addonId,
                'price' => 1.50,
            ]);
        }

        return $orderId;
    }
}
