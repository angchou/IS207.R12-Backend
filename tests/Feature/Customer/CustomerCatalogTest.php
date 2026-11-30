<?php

namespace Tests\Feature\Customer;

use App\Services\Customer\CatalogService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerCatalogTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        app(CatalogService::class)->invalidate();
    }

    public function test_public_catalog_bootstrap_and_etag_304(): void
    {
        $response = $this->getJson('/api/customer/catalog');

        $response
            ->assertOk()
            ->assertHeader('ETag')
            ->assertJsonStructure([
                'categories' => [['category_id', 'category_name']],
                'products' => [['product_id', 'product_name', 'sizes', 'addons', 'rating', 'min_price']],
                'combos' => [['combo_id', 'combo_name', 'price', 'original_price', 'is_orderable', 'items']],
                'addons' => [['addon_id', 'addon_name', 'price']],
                'payment_methods' => [['payment_id', 'payment_name']],
            ]);

        $etag = $response->headers->get('ETag');

        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/customer/catalog')
            ->assertStatus(304);
    }

    public function test_unavailable_products_are_hidden_and_combo_orderability_reflects_items(): void
    {
        // Mark product 1 as UNAVAILABLE
        DB::table('products')->where('product_id', 1)->update(['status' => 'UNAVAILABLE']);
        app(CatalogService::class)->invalidate();

        $productsResponse = $this->getJson('/api/customer/products');
        $productsResponse->assertOk();

        $productIds = collect($productsResponse->json('data'))->pluck('product_id')->all();
        $this->assertNotContains(1, $productIds);

        $this->getJson('/api/customer/products/1')->assertNotFound();

        // Combo 1 includes product_size_id = 2 (product_id = 1), so it must become not orderable
        $combo1 = $this->getJson('/api/customer/combos/1');
        $combo1->assertOk()->assertJsonPath('data.is_orderable', false);

        // Combo 2 does not include product 1, so it remains orderable
        $combo2 = $this->getJson('/api/customer/combos/2');
        $combo2->assertOk()->assertJsonPath('data.is_orderable', true);
    }

    public function test_product_filtering_search_sorting_and_pagination(): void
    {
        $byCategory = $this->getJson('/api/customer/products?category_id=2');
        $byCategory->assertOk();
        foreach ($byCategory->json('data') as $product) {
            $this->assertSame(2, $product['category_id']);
        }

        $bySearch = $this->getJson('/api/customer/products?search=Pepperoni');
        $bySearch->assertOk();
        $this->assertCount(1, $bySearch->json('data'));
        $this->assertStringContainsString('Pepperoni', $bySearch->json('data.0.product_name'));

        $sorted = $this->getJson('/api/customer/products?sort=price_asc&per_page=3&page=1');
        $sorted->assertOk()
            ->assertJsonPath('meta.per_page', 3)
            ->assertJsonCount(3, 'data');

        $prices = collect($sorted->json('data'))->pluck('min_price')->all();
        $expected = $prices;
        sort($expected);
        $this->assertSame($expected, $prices);
    }
}
