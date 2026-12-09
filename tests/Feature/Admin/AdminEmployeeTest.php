<?php

namespace Tests\Feature\Admin;

use App\Models\Account;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminEmployeeTest extends TestCase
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

        // Keep deterministic staff state inside the rolled-back transaction
        Account::whereIn('role_id', [2, 3])
            ->where('account_id', '!=', $this->admin->account_id)
            ->delete();
    }

    public function test_admin_can_list_filter_create_update_and_delete_staff_accounts(): void
    {
        Sanctum::actingAs($this->admin);

        // Create a Shipper account
        $createRes = $this->postJson('/api/admin/employees', [
            'username' => 'shipper_alex',
            'email' => 'SHIPPER.ALEX@foodstore.com',
            'role_id' => 3,
            'password' => 'secret123',
        ]);

        $createRes
            ->assertCreated()
            ->assertJsonPath('data.username', 'shipper_alex')
            ->assertJsonPath('data.email', 'shipper.alex@foodstore.com')
            ->assertJsonPath('data.role_id', 3)
            ->assertJsonPath('data.role_name', 'Shipper')
            ->assertJsonMissingPath('data.password');

        $shipperId = (int) $createRes->json('data.account_id');

        // Verify password was properly hashed in DB
        $storedShipper = Account::findOrFail($shipperId);
        $this->assertTrue(Hash::check('secret123', $storedShipper->password));

        // List all staff (must exclude Customer accounts)
        $listRes = $this->getJson('/api/admin/employees');
        $listRes
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.admins', 1)
            ->assertJsonPath('meta.shippers', 1)
            ->assertJsonCount(2, 'roles');

        $listedEmails = collect($listRes->json('data'))->pluck('email')->all();
        $this->assertNotContains($this->customer->email, $listedEmails);

        // Filter by role_id and search query
        $this->getJson('/api/admin/employees?role_id=3&search=alex')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.account_id', $shipperId);

        // Update staff account without changing password
        $this->putJson("/api/admin/employees/{$shipperId}", [
            'username' => 'shipper_alex_updated',
            'email' => 'shipper.alex@foodstore.com',
            'role_id' => 2, // promote to Admin
            'password' => '',
        ])
            ->assertOk()
            ->assertJsonPath('data.username', 'shipper_alex_updated')
            ->assertJsonPath('data.role_name', 'Admin');

        $this->assertTrue(Hash::check('secret123', $storedShipper->fresh()->password));

        // Delete the newly created staff account
        $this->deleteJson("/api/admin/employees/{$shipperId}")->assertOk();
        $this->assertDatabaseMissing('accounts', ['account_id' => $shipperId]);
    }

    public function test_staff_validation_customer_isolation_and_last_admin_protection(): void
    {
        Sanctum::actingAs($this->admin);

        // Reject duplicate email
        $this->postJson('/api/admin/employees', [
            'username' => 'dup',
            'email' => 'admin@mail.com',
            'role_id' => 3,
            'password' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        // Reject Customer role_id (1)
        $this->postJson('/api/admin/employees', [
            'username' => 'not_staff',
            'email' => 'notstaff@example.com',
            'role_id' => 1,
            'password' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['role_id']);

        // Reject short password
        $this->postJson('/api/admin/employees', [
            'username' => 'short_pw',
            'email' => 'short@example.com',
            'role_id' => 3,
            'password' => '123',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Cannot view, update, or delete a Customer via /employees
        $this->getJson("/api/admin/employees/{$this->customer->account_id}")->assertNotFound();
        $this->deleteJson("/api/admin/employees/{$this->customer->account_id}")->assertNotFound();

        // Cannot demote the last remaining Admin
        $this->putJson("/api/admin/employees/{$this->admin->account_id}", [
            'username' => 'admin',
            'email' => 'admin@mail.com',
            'role_id' => 3,
        ])->assertStatus(422)->assertJsonValidationErrors(['role_id']);

        // Cannot delete own logged-in Admin account
        $this->deleteJson("/api/admin/employees/{$this->admin->account_id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['account_id']);
    }

    public function test_admin_employees_supports_server_side_pagination(): void
    {
        Sanctum::actingAs($this->admin);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/admin/employees', [
                'username' => "shipper_page_{$i}",
                'email' => "shipper.page{$i}@foodstore.com",
                'role_id' => 3,
                'password' => 'secret123',
            ])->assertCreated();
        }

        // Total staff = 6 (1 admin + 5 shippers), per_page = 2 => 3 pages
        $this->getJson('/api/admin/employees?per_page=2&page=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('meta.filtered_total', 6)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/admin/employees?role_id=3&per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.filtered_total', 5)
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.last_page', 3);
    }
}
