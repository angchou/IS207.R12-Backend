<?php

namespace Tests\Feature\Customer;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerOrderFlowTest extends TestCase
{
    use DatabaseTransactions;

    private Account $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
    }

    public function test_complete_checkout_points_history_cancel_and_rating_lifecycle(): void
    {
        Sanctum::actingAs($this->customer);

        // 1. Add product_size 2 ($11.49) + addon 1 ($1.25) x2 = $25.48, plus combo 1 ($24.99) = $50.47
        $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 2,
            'addon_ids' => [1],
            'quantity' => 2,
        ])->assertCreated();

        $this->postJson('/api/customer/cart/items', [
            'type' => 'combo',
            'combo_id' => 1,
            'quantity' => 1,
        ])->assertCreated();

        // 2. Place order using 200 loyalty points ($2.00 discount) => total = $48.47, earned_point = 484
        // Starting points: 300 -> 300 - 200 + 484 = 584
        $orderRes = $this->postJson('/api/customer/orders', [
            'payment_id' => 1,
            'receiver_name' => 'Nguyen Van A',
            'phone_number' => '0901234567',
            'city' => 'Ho Chi Minh City',
            'district' => 'Thu Duc City',
            'address' => '123 Vo Van Ngan',
            'customer_note' => 'Extra napkins please',
            'used_point' => 200,
            'save_shipping_info' => true,
        ]);

        $orderRes->assertCreated()
            ->assertJsonPath('data.total', 48.47)
            ->assertJsonPath('data.used_point', 200)
            ->assertJsonPath('data.earned_point', 484)
            ->assertJsonPath('data.current_status', 'PENDING')
            ->assertJsonPath('data.can_cancel', true)
            ->assertJsonPath('data.can_rate', false)
            ->assertJsonPath('user_point', 584)
            ->assertJsonCount(2, 'data.details');

        $orderId = $orderRes->json('data.order_id');

        // Cart must be empty after checkout
        $this->getJson('/api/customer/cart')
            ->assertOk()
            ->assertJsonPath('data.item_count', 0);

        // Shipping info saved
        $this->assertDatabaseHas('shipping_infos', [
            'account_id' => $this->customer->account_id,
            'address' => '123 Vo Van Ngan',
        ]);

        // 3. Cannot rate a PENDING order
        $this->postJson("/api/customer/orders/{$orderId}/rating", ['rating' => 5])
            ->assertStatus(422);

        // 4. Transition order to COMPLETED in DB and rate it
        $completedStatusId = DB::table('statuses')->where('status_name', 'COMPLETED')->value('status_id');
        DB::table('order_statuses')->insert([
            'status_id' => $completedStatusId,
            'order_id' => $orderId,
            'created_at' => now(),
        ]);

        // Cannot cancel a COMPLETED order
        $this->postJson("/api/customer/orders/{$orderId}/cancel", ['cancel_reason' => 'Too late'])
            ->assertStatus(422);

        $beforeProduct = DB::table('products')->where('product_id', 1)->first();
        $beforeCombo = DB::table('combos')->where('combo_id', 1)->first();

        $rateRes = $this->postJson("/api/customer/orders/{$orderId}/rating", ['rating' => 5]);
        $rateRes->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.can_rate', false);

        // Product & Combo aggregates must increment atomically
        $afterProduct = DB::table('products')->where('product_id', 1)->first();
        $afterCombo = DB::table('combos')->where('combo_id', 1)->first();
        $this->assertSame($beforeProduct->review_count + 1, $afterProduct->review_count);
        $this->assertSame($beforeProduct->total_rating + 5, $afterProduct->total_rating);
        $this->assertSame($beforeCombo->review_count + 1, $afterCombo->review_count);
        $this->assertSame($beforeCombo->total_rating + 5, $afterCombo->total_rating);

        // Cannot rate twice
        $this->postJson("/api/customer/orders/{$orderId}/rating", ['rating' => 4])
            ->assertStatus(422);

        // Filter completed & rated orders
        $this->getJson('/api/customer/orders?status=COMPLETED&rated=rated')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_id', $orderId);
    }

    public function test_cancelling_pending_order_restores_loyalty_points(): void
    {
        Sanctum::actingAs($this->customer);

        $this->postJson('/api/customer/cart/items', [
            'type' => 'combo',
            'combo_id' => 2,
            'quantity' => 1,
        ])->assertCreated();

        $placed = $this->postJson('/api/customer/orders', [
            'payment_id' => 2,
            'receiver_name' => 'Nguyen Van A',
            'phone_number' => '0901234567',
            'city' => 'Ho Chi Minh City',
            'district' => 'Thu Duc City',
            'address' => '123 Vo Van Ngan',
            'used_point' => 100,
        ])->assertCreated();

        // Combo 2 = $18.50, -100pts ($1) => $17.50, earned = 175 => 300 - 100 + 175 = 375
        $this->assertSame(375, $placed->json('user_point'));
        $orderId = $placed->json('data.order_id');

        $cancelled = $this->postJson("/api/customer/orders/{$orderId}/cancel", [
            'cancel_reason' => 'Changed my mind',
        ]);

        $cancelled->assertOk()
            ->assertJsonPath('data.current_status', 'CANCELED')
            ->assertJsonPath('data.cancel_reason', 'Changed my mind')
            ->assertJsonPath('data.can_cancel', false)
            ->assertJsonPath('user_point', 300);
    }

    public function test_checkout_validation_and_order_ownership_isolation(): void
    {
        Sanctum::actingAs($this->customer);

        // Empty cart cannot checkout
        $this->postJson('/api/customer/orders', [
            'payment_id' => 1,
            'receiver_name' => 'A',
            'phone_number' => '0901234567',
            'city' => 'HCM',
            'district' => 'D1',
            'address' => '1 Street',
        ])->assertStatus(422)->assertJsonValidationErrors(['cart']);

        // Add item and place valid order
        $this->postJson('/api/customer/cart/items', [
            'type' => 'combo',
            'combo_id' => 3,
            'quantity' => 1,
        ])->assertCreated();

        // Exceeding point balance rejected
        $this->postJson('/api/customer/orders', [
            'payment_id' => 1,
            'receiver_name' => 'A',
            'phone_number' => '0901234567',
            'city' => 'HCM',
            'district' => 'D1',
            'address' => '1 Street',
            'used_point' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors(['used_point']);

        $orderId = $this->postJson('/api/customer/orders', [
            'payment_id' => 1,
            'receiver_name' => 'A',
            'phone_number' => '0901234567',
            'city' => 'HCM',
            'district' => 'D1',
            'address' => '1 Street',
        ])->assertCreated()->json('data.order_id');

        // Another customer cannot view, cancel, or rate this order
        $other = Account::create([
            'role_id' => 1,
            'username' => 'other_cust',
            'email' => 'other.cust@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);
        Sanctum::actingAs($other);

        $this->getJson("/api/customer/orders/{$orderId}")->assertNotFound();
        $this->postJson("/api/customer/orders/{$orderId}/cancel")->assertNotFound();
        $this->postJson("/api/customer/orders/{$orderId}/rating", ['rating' => 5])->assertNotFound();
    }
}
