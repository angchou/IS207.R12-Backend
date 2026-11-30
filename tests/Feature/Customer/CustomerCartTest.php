<?php

namespace Tests\Feature\Customer;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerCartTest extends TestCase
{
    use DatabaseTransactions;

    private Account $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
    }

    public function test_customer_cart_add_merge_update_remove_and_clear(): void
    {
        Sanctum::actingAs($this->customer);

        $this->getJson('/api/customer/cart')
            ->assertOk()
            ->assertJsonPath('data.item_count', 0)
            ->assertJsonPath('data.subtotal', 0);

        // Add product_size_id 2 ($11.49) with addons [2 ($1.80), 1 ($1.25)] => $14.54
        $add1 = $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 2,
            'addon_ids' => [2, 1],
            'quantity' => 1,
        ]);

        $add1->assertCreated()
            ->assertJsonPath('data.item_count', 1)
            ->assertJsonPath('data.subtotal', 14.54);

        // Adding same product_size with reversed addon order [1, 2] must merge into quantity 2
        $add2 = $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 2,
            'addon_ids' => [1, 2],
            'quantity' => 1,
        ]);

        $add2->assertCreated()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.item_count', 2)
            ->assertJsonPath('data.subtotal', 29.08);

        // Add same product_size with different addon [1] => separate cart row
        $add3 = $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 2,
            'addon_ids' => [1],
            'quantity' => 1,
        ]);

        $add3->assertCreated()->assertJsonCount(2, 'data.items');
        $secondDetailId = $add3->json('data.items.1.cart_detail_id');

        // Updating second row's addons to [1, 2] must merge with first row => total quantity 3
        $merged = $this->putJson("/api/customer/cart/items/{$secondDetailId}", [
            'quantity' => 1,
            'addon_ids' => [1, 2],
        ]);

        $merged->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.item_count', 3)
            ->assertJsonPath('data.subtotal', 43.62);

        // Add combo 1 ($24.99)
        $comboAdd = $this->postJson('/api/customer/cart/items', [
            'type' => 'combo',
            'combo_id' => 1,
            'quantity' => 1,
        ]);

        $comboAdd->assertCreated()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.item_count', 4)
            ->assertJsonPath('data.subtotal', 68.61);

        $comboDetailId = collect($comboAdd->json('data.items'))
            ->firstWhere('type', 'combo')['cart_detail_id'];

        // Remove combo item
        $this->deleteJson("/api/customer/cart/items/{$comboDetailId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        // Clear cart
        $this->deleteJson('/api/customer/cart')
            ->assertOk()
            ->assertJsonPath('data.item_count', 0);
    }

    public function test_cart_rejects_invalid_addons_unavailable_items_and_cross_account_access(): void
    {
        Sanctum::actingAs($this->customer);

        // Addon 5 (Mozzarella) is not mapped to product 1
        $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 1,
            'addon_ids' => [5],
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors(['addon_ids']);

        // Unavailable product cannot be added
        DB::table('products')->where('product_id', 6)->update(['status' => 'UNAVAILABLE']);
        $this->postJson('/api/customer/cart/items', [
            'type' => 'product',
            'product_size_id' => 14,
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors(['product_size_id']);

        // Add valid item for customer 1
        $added = $this->postJson('/api/customer/cart/items', [
            'type' => 'combo',
            'combo_id' => 2,
            'quantity' => 1,
        ])->assertCreated();
        $detailId = $added->json('data.items.0.cart_detail_id');

        // Another customer cannot touch customer 1's cart item
        $other = Account::create([
            'role_id' => 1,
            'username' => 'intruder',
            'email' => 'intruder@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);
        Sanctum::actingAs($other);

        $this->putJson("/api/customer/cart/items/{$detailId}", ['quantity' => 5])
            ->assertNotFound();
        $this->deleteJson("/api/customer/cart/items/{$detailId}")
            ->assertNotFound();
    }

    public function test_guest_cart_sync_merges_multiple_items_in_one_call(): void
    {
        Sanctum::actingAs($this->customer);

        $response = $this->postJson('/api/customer/cart/sync', [
            'items' => [
                ['type' => 'product', 'product_size_id' => 1, 'addon_ids' => [1], 'quantity' => 2],
                ['type' => 'combo', 'combo_id' => 1, 'quantity' => 1],
            ],
        ]);

        $response->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.item_count', 3);
    }
}
