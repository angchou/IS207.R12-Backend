<?php

namespace Tests\Feature\Admin;

use App\Models\Account;
use App\Models\Banner;
use App\Services\Admin\BannerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBannerTest extends TestCase
{
    use DatabaseTransactions;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('banners')->delete();
        $this->seed(DatabaseSeeder::class);
        $this->admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        app(BannerService::class)->invalidateCache();
    }

    public function test_admin_can_crud_publish_activate_and_sync_banner_to_customer_endpoint(): void
    {
        Sanctum::actingAs($this->admin);

        // Seeded banners exist with banner 1 active
        $this->getJson('/api/admin/banners')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.banner_id', 1)
            ->assertJsonPath('data.0.is_active', true);

        // Public customer banner endpoint returns active banner + ETag 304
        $publicRes = $this->getJson('/api/customer/banner');
        $publicRes
            ->assertOk()
            ->assertHeader('ETag')
            ->assertJsonPath('data.banner_id', 1);

        $etag = $publicRes->headers->get('ETag');
        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/customer/banner')
            ->assertStatus(304);

        // Create a new draft campaign
        $createRes = $this->postJson('/api/admin/banners', [
            'banner_title' => 'Summer Smash Special',
            'is_active' => false,
            'source_type' => 'PRODUCT',
            'product_id' => 1,
            'product_size_id' => 2,
            'hero_badge' => 'SUMMER SPECIAL',
            'headline_main' => 'Sizzling',
            'headline_highlight' => 'Summer Burgers',
            'headline_sub' => 'Today',
            'featured_name' => 'Firecracker Jalapeno Beef Smash',
            'price' => 11.49,
            'original_price' => 14.99,
            'tag' => 'spicy',
            'status' => 'AVAILABLE',
            'top_promo_enabled' => true,
            'top_promo_text' => 'SUMMER DEAL ACTIVE',
        ]);

        $createRes
            ->assertCreated()
            ->assertJsonPath('data.banner_title', 'Summer Smash Special')
            ->assertJsonPath('data.is_active', false);

        $newBannerId = (int) $createRes->json('data.banner_id');

        // Reject mismatched product_size_id (product_size 4 belongs to product 2, not product 1)
        $this->putJson("/api/admin/banners/{$newBannerId}", [
            'source_type' => 'PRODUCT',
            'product_id' => 1,
            'product_size_id' => 4,
        ])->assertStatus(422)->assertJsonValidationErrors(['product_size_id']);

        // Save & Publish new banner => atomically deactivates all others and invalidates public cache
        $this->putJson("/api/admin/banners/{$newBannerId}", [
            'banner_title' => 'Summer Smash Live',
            'is_active' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertSame(1, Banner::where('is_active', true)->count());
        $this->assertFalse((bool) Banner::findOrFail(1)->is_active);

        $this->getJson('/api/customer/banner')
            ->assertOk()
            ->assertJsonPath('data.banner_id', $newBannerId)
            ->assertJsonPath('data.banner_title', 'Summer Smash Live');

        // Activate banner 2 via /activate endpoint
        $this->postJson('/api/admin/banners/2/activate')
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->getJson('/api/customer/banner')
            ->assertOk()
            ->assertJsonPath('data.banner_id', 2);
    }

    public function test_banner_delete_promotes_replacement_and_blocks_deleting_last_campaign(): void
    {
        Sanctum::actingAs($this->admin);

        // Delete active banner 1 -> another banner must automatically become active
        $this->deleteJson('/api/admin/banners/1')
            ->assertOk()
            ->assertJsonPath('data.deleted_id', 1);

        $this->assertSame(1, Banner::where('is_active', true)->count());

        // Delete banner 2 -> only banner 3 remains
        $this->deleteJson('/api/admin/banners/2')->assertOk();

        // Deleting the last remaining banner must fail with 422
        $this->deleteJson('/api/admin/banners/3')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['banner_id']);
    }

    public function test_admin_can_upload_valid_banner_image_and_invalid_file_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        Storage::fake('public');

        $pngBinary = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('hero.png', (string) $pngBinary);

        $res = $this->postJson('/api/admin/banners/upload-image', [
            'image' => $file,
        ]);

        $res->assertCreated()
            ->assertJsonStructure([
                'message',
                'data' => ['path', 'url'],
            ]);

        Storage::disk('public')->assertExists($res->json('data.path'));

        // Reject non-image file
        $badFile = UploadedFile::fake()->create('script.php', 10, 'application/x-php');
        $this->postJson('/api/admin/banners/upload-image', [
            'image' => $badFile,
        ])->assertStatus(422)->assertJsonValidationErrors(['image']);
    }
}
