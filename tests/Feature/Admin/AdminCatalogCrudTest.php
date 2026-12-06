<?php

namespace Tests\Feature\Admin;

use App\Models\Account;
use App\Services\Customer\CatalogService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCatalogCrudTest extends TestCase
{
    use DatabaseTransactions;

    private Account $admin;

    private Account $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        $this->customer = Account::where('email', 'customer@mail.com')->firstOrFail();
        app(CatalogService::class)->invalidate();
    }

    public function test_admin_can_manage_categories_sizes_and_products_with_cache_invalidation(): void
    {
        Sanctum::actingAs($this->admin);

        // Warm customer catalog cache first
        $this->getJson('/api/customer/catalog')->assertOk();

        // Create product category and size
        $catId = (int) $this->postJson('/api/admin/categories', [
            'category_name' => 'Desserts',
        ])->assertCreated()->json('data.category_id');

        $sizeId = (int) $this->postJson('/api/admin/sizes', [
            'size_name' => 'Extra Large',
        ])->assertCreated()->json('data.size_id');

        // Create product with 2 sizes and 1 addon
        $productRes = $this->postJson('/api/admin/products', [
            'category_id' => $catId,
            'product_name' => 'Molten Lava Brownie',
            'description' => 'Warm chocolate brownie',
            'image' => 'https://example.com/brownie.jpg',
            'status' => 'AVAILABLE',
            'tag' => 'hot',
            'sizes' => [
                ['size_id' => 1, 'price' => 5.50],
                ['size_id' => $sizeId, 'price' => 8.50],
            ],
            'addon_ids' => [1],
        ]);

        $productRes
            ->assertCreated()
            ->assertJsonPath('data.product_name', 'Molten Lava Brownie')
            ->assertJsonPath('data.min_price', 5.5)
            ->assertJsonCount(2, 'data.sizes')
            ->assertJsonCount(1, 'data.addons');

        $productId = (int) $productRes->json('data.product_id');
        $smallProductSizeId = (int) $productRes->json('data.sizes.0.product_size_id');

        // Customer catalog must reflect new product immediately (cache invalidated)
        $this->getJson("/api/customer/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.product_name', 'Molten Lava Brownie');

        // Cannot delete category while it still has products
        $this->deleteJson("/api/admin/categories/{$catId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);

        // Update product: change price in-place preserving product_size_id
        $updateRes = $this->putJson("/api/admin/products/{$productId}", [
            'category_id' => $catId,
            'product_name' => 'Double Molten Brownie',
            'description' => 'Extra fudge',
            'status' => 'AVAILABLE',
            'tag' => 'hot',
            'sizes' => [
                ['size_id' => 1, 'price' => 6.00],
            ],
            'addon_ids' => [1, 2],
        ]);

        $updateRes
            ->assertOk()
            ->assertJsonPath('data.sizes.0.product_size_id', $smallProductSizeId)
            ->assertJsonPath('data.sizes.0.price', 6)
            ->assertJsonCount(2, 'data.addons');

        // Toggle status to UNAVAILABLE -> hidden from customer catalog
        $this->patchJson("/api/admin/products/{$productId}/status", [
            'status' => 'UNAVAILABLE',
        ])->assertOk()->assertJsonPath('data.status', 'UNAVAILABLE');

        $this->getJson("/api/customer/products/{$productId}")->assertNotFound();

        // Admin still sees UNAVAILABLE product
        $this->getJson("/api/admin/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'UNAVAILABLE');

        // Delete unused product and empty category
        $this->deleteJson("/api/admin/products/{$productId}")->assertOk();
        $this->deleteJson("/api/admin/categories/{$catId}")->assertOk();
    }

    public function test_admin_can_manage_addons_and_combos_and_order_history_is_protected(): void
    {
        Sanctum::actingAs($this->admin);

        // Create Add-on category & Add-on
        $addonCatId = (int) $this->postJson('/api/admin/addon-categories', [
            'category_name' => 'Special Toppings',
        ])->assertCreated()->json('data.category_id');

        $addonId = (int) $this->postJson('/api/admin/addons', [
            'category_id' => $addonCatId,
            'addon_name' => 'Truffle Aioli Drizzle',
            'price' => 2.25,
            'description' => 'Black truffle mayo',
        ])->assertCreated()->json('data.addon_id');

        $this->putJson("/api/admin/addons/{$addonId}", [
            'category_id' => $addonCatId,
            'addon_name' => 'Truffle Aioli Premium',
            'price' => 2.50,
        ])->assertOk()->assertJsonPath('data.price', 2.5);

        // Create Combo (reject original_price < price first)
        $this->postJson('/api/admin/combos', [
            'combo_name' => 'Invalid Price Combo',
            'price' => 25.00,
            'original_price' => 20.00,
            'badge' => 'DEAL',
            'tag' => 'hot',
            'items' => [['product_size_id' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['original_price']);

        $comboId = (int) $this->postJson('/api/admin/combos', [
            'combo_name' => 'Duo Lunch Deal',
            'price' => 15.99,
            'original_price' => 20.00,
            'badge' => 'LUNCH DEAL',
            'tag' => 'hot',
            'status' => 'AVAILABLE',
            'items' => [
                ['product_size_id' => 1, 'status' => 'AVAILABLE'],
                ['product_size_id' => 14, 'status' => 'AVAILABLE'],
            ],
        ])->assertCreated()->assertJsonCount(2, 'data.items')->json('data.combo_id');

        // Seed an order referencing this combo and addon => deleting either must be blocked (422)
        $orderId = DB::table('orders')->insertGetId([
            'payment_id' => 1,
            'account_id' => $this->customer->account_id,
            'total' => 18.49,
            'earned_point' => 184,
            'used_point' => 0,
            'receiver_name' => 'History Guard',
            'phone_number' => '0901234567',
            'full_address' => '1 Main St',
            'rating' => 0,
            'created_at' => now(),
        ]);

        $orderDetailId = DB::table('order_details')->insertGetId([
            'order_id' => $orderId,
            'product_size_id' => null,
            'combo_id' => $comboId,
            'quantity' => 1,
            'unit_price' => 15.99,
            'total' => 18.49,
        ]);

        DB::table('addon_order_details')->insert([
            'order_detail_id' => $orderDetailId,
            'addon_id' => $addonId,
            'price' => 2.50,
        ]);

        $this->deleteJson("/api/admin/combos/{$comboId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['combo_id']);

        $this->deleteJson("/api/admin/addons/{$addonId}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['addon_id']);

        // Admin can still deactivate combo instead of deleting
        $this->patchJson("/api/admin/combos/{$comboId}/status", [
            'status' => 'UNAVAILABLE',
        ])->assertOk()->assertJsonPath('data.status', 'UNAVAILABLE');
    }
}
