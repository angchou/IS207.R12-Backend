<?php

namespace Tests\Feature\Admin;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOrderManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Account $admin;

    private Account $customer;

    private Account $shipper;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('orders')->delete();
        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
        $this->shipper = Account::create([
            'role_id' => 3,
            'username' => 'david_shipper',
            'email' => 'david.shipper@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);
    }

    public function test_admin_can_list_filter_search_and_inspect_order_details(): void
    {
        Sanctum::actingAs($this->admin);

        $pendingOrderId = $this->seedOrder('Alice Nguyen', '0901112222', 25.50, 1, null);
        $deliveringOrderId = $this->seedOrder('Bob Tran', '0909998888', 42.00, 3, $this->shipper->account_id);

        // Filter using frontend display alias "Delivering" (mapped to DB "IN TRANSIT")
        $this->getJson('/api/admin/orders?status=Delivering')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_id', $deliveringOrderId)
            ->assertJsonPath('data.0.status_name', 'Delivering')
            ->assertJsonPath('data.0.raw_status', 'IN TRANSIT')
            ->assertJsonPath('data.0.shipper_name', 'david_shipper');

        // Search by formatted order code (#ORD-xxx)
        $this->getJson("/api/admin/orders?search=%23ORD-{$pendingOrderId}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_id', $pendingOrderId);

        // Search by phone number
        $this->getJson('/api/admin/orders?search=0909998888')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.receiver_name', 'Bob Tran');

        // Show single hydrated order with details & status history
        $this->getJson("/api/admin/orders/{$deliveringOrderId}")
            ->assertOk()
            ->assertJsonPath('data.order_code', "#ORD-{$deliveringOrderId}")
            ->assertJsonCount(1, 'data.details')
            ->assertJsonCount(1, 'data.status_history');

        $this->getJson('/api/admin/orders/999999')->assertNotFound();
    }

    public function test_admin_can_assign_shipper_advance_status_and_cancel_with_point_restoration(): void
    {
        Sanctum::actingAs($this->admin);

        $orderId = $this->seedOrder('Charlie Le', '0912345678', 30.00, 1, null, 100, 300);

        // Reject assigning non-shipper (customer) as delivery staff
        $this->patchJson("/api/admin/orders/{$orderId}/assign-shipper", [
            'delivery_id' => $this->customer->account_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['delivery_id']);

        // Assign valid shipper
        $this->patchJson("/api/admin/orders/{$orderId}/assign-shipper", [
            'delivery_id' => $this->shipper->account_id,
        ])
            ->assertOk()
            ->assertJsonPath('data.delivery_id', $this->shipper->account_id)
            ->assertJsonPath('data.shipper_name', 'david_shipper');

        // Advance status PENDING -> PREPARING -> COMPLETED
        $this->patchJson("/api/admin/orders/{$orderId}/status", [
            'status_name' => 'Preparing',
        ])->assertOk()->assertJsonPath('data.status_name', 'Preparing');

        $this->patchJson("/api/admin/orders/{$orderId}/status", [
            'status_name' => 'Completed',
        ])->assertOk()->assertJsonPath('data.status_name', 'Completed');

        // Cannot modify already COMPLETED order
        $this->patchJson("/api/admin/orders/{$orderId}/status", [
            'status_name' => 'Canceled',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);

        // Cancel a separate PENDING order and verify customer loyalty points restore
        $this->customer->update(['point' => 500]);
        $cancelOrderId = $this->seedOrder('Dana Pham', '0933445566', 20.00, 1, null, 100, 200);

        $this->patchJson("/api/admin/orders/{$cancelOrderId}/status", [
            'status_name' => 'Canceled',
            'cancel_reason' => 'Out of ingredients',
        ])
            ->assertOk()
            ->assertJsonPath('data.status_name', 'Canceled')
            ->assertJsonPath('data.cancel_reason', 'Out of ingredients');

        // 500 + 100 (refunded used_point) - 200 (revoked earned_point) = 400
        $this->assertSame(400, (int) $this->customer->fresh()->point);
    }

    private function seedOrder(
        string $receiverName,
        string $phone,
        float $total,
        int $statusId,
        ?int $deliveryId,
        int $usedPoint = 0,
        int $earnedPoint = 250
    ): int {
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'payment_id' => 1,
            'account_id' => $this->customer->account_id,
            'delivery_id' => $deliveryId,
            'total' => $total,
            'earned_point' => $earnedPoint,
            'used_point' => $usedPoint,
            'customer_note' => 'Ring bell',
            'receiver_name' => $receiverName,
            'phone_number' => $phone,
            'full_address' => '123 Le Loi, District 1, HCMC',
            'cancel_reason' => null,
            'rating' => 0,
            'created_at' => $now,
        ]);

        DB::table('order_details')->insert([
            'order_id' => $orderId,
            'product_size_id' => 1,
            'combo_id' => null,
            'quantity' => 1,
            'unit_price' => 8.99,
            'total' => 8.99,
        ]);

        DB::table('order_statuses')->insert([
            'status_id' => $statusId,
            'order_id' => $orderId,
            'created_at' => $now,
        ]);

        return $orderId;
    }
}
