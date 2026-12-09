<?php

namespace Tests\Feature\Customer;

use App\Models\Account;
use App\Models\ShippingInfo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAuthAndProfileTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_can_register_login_fetch_user_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/register', [
            'username' => 'new_customer',
            'email' => 'new.customer@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $registerResponse
            ->assertCreated()
            ->assertJsonPath('user.email', 'new.customer@example.com')
            ->assertJsonPath('user.role_name', 'Customer')
            ->assertJsonPath('user.point', 0);

        $this->assertDatabaseHas('carts', [
            'account_id' => $registerResponse->json('user.account_id'),
        ]);

        // Duplicate email must fail validation
        $this->postJson('/api/register', [
            'username' => 'another',
            'email' => 'new.customer@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'new.customer@example.com',
            'password' => 'secret123',
        ]);

        $loginResponse->assertOk()->assertJsonPath('user.username', 'new_customer');
        $token = $loginResponse->json('access_token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'new.customer@example.com')
            ->assertJsonPath('role_name', 'Customer');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();
    }

    public function test_non_customer_roles_cannot_access_customer_protected_endpoints(): void
    {
        $admin = Account::where('email', 'admin@mail.com')->firstOrFail();
        Sanctum::actingAs($admin);

        $this->getJson('/api/customer/profile')->assertForbidden();
        $this->getJson('/api/customer/cart')->assertForbidden();
        $this->getJson('/api/customer/orders')->assertForbidden();

        $shipper = Account::create([
            'role_id' => 3,
            'username' => 'shipper_1',
            'email' => 'shipper@example.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);

        Sanctum::actingAs($shipper);
        $this->getJson('/api/customer/cart')->assertForbidden();
    }

    public function test_customer_can_view_and_update_profile_and_manage_shipping_infos(): void
    {
        $customer = Account::where('email', 'customer@mail.com')->firstOrFail();
        $otherCustomer = Account::create([
            'role_id' => 1,
            'username' => 'other_user',
            'email' => 'other@example.com',
            'password' => Hash::make('123456'),
            'point' => 50,
        ]);
        $otherInfo = ShippingInfo::create([
            'account_id' => $otherCustomer->account_id,
            'receiver_name' => 'Other Receiver',
            'phone_number' => '0999888777',
            'city' => 'Hanoi',
            'district' => 'Ba Dinh',
            'address' => '100 Kim Ma',
        ]);

        Sanctum::actingAs($customer);

        $this->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'customer@mail.com')
            ->assertJsonPath('data.point', 300);

        $this->putJson('/api/customer/profile', [
            'username' => 'updated_customer',
            'email' => 'customer.updated@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('data.username', 'updated_customer')
            ->assertJsonPath('data.email', 'customer.updated@example.com');

        // Reject updating to another user's email
        $this->putJson('/api/customer/profile', [
            'email' => 'other@example.com',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $createRes = $this->postJson('/api/customer/shipping-infos', [
            'receiver_name' => 'Le Thi B',
            'phone_number' => '0912345678',
            'city' => 'Ho Chi Minh City',
            'district' => 'District 1',
            'address' => '22 Le Loi',
        ]);

        $createRes->assertCreated()->assertJsonPath('data.receiver_name', 'Le Thi B');
        $infoId = $createRes->json('data.info_id');

        $this->putJson("/api/customer/shipping-infos/{$infoId}", [
            'receiver_name' => 'Le Thi B Updated',
            'phone_number' => '0912345678',
            'city' => 'Ho Chi Minh City',
            'district' => 'District 3',
            'address' => '99 Vo Van Tan',
        ])->assertOk()->assertJsonPath('data.district', 'District 3');

        // Cannot modify or delete another customer's shipping info
        $this->deleteJson("/api/customer/shipping-infos/{$otherInfo->info_id}")
            ->assertNotFound();

        $this->deleteJson("/api/customer/shipping-infos/{$infoId}")
            ->assertOk();
    }
}
