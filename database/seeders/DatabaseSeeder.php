<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Khởi tạo danh sách Roles (Quyền người dùng)
        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'role_name' => 'Customer'],
            ['role_id' => 2, 'role_name' => 'Admin'],
            ['role_id' => 3, 'role_name' => 'Shipper'],
        ]);

        // 2. Khởi tạo danh sách Phương thức thanh toán (COD & MoMo Wallet)
        DB::table('payment_methods')->insertOrIgnore([
            ['payment_id' => 1, 'payment_name' => 'COD'],
            ['payment_id' => 3, 'payment_name' => 'MoMo Wallet'],
        ]);

        // 3. Khởi tạo các Trạng thái đơn hàng (Statuses)
        DB::table('statuses')->insertOrIgnore([
            ['status_id' => 1, 'status_name' => 'PENDING'],
            ['status_id' => 2, 'status_name' => 'PREPARING'],
            ['status_id' => 3, 'status_name' => 'IN TRANSIT'],
            ['status_id' => 4, 'status_name' => 'COMPLETED'],
            ['status_id' => 5, 'status_name' => 'CANCELED'],
        ]);

        // 4. Tạo sẵn 1 Tài khoản Admin mẫu để test Đăng nhập
        if (! DB::table('accounts')->where('email', 'admin@mail.com')->exists()) {
            DB::table('accounts')->insertOrIgnore([
                'role_id' => 2, // Admin
                'username' => 'admin',
                'email' => 'admin@mail.com',
                'password' => Hash::make('123456'),
                'point' => 0,
            ]);
        }

        // 5. Tạo sẵn 1 Tài khoản Shipper mẫu để test Delivery
        DB::table('accounts')->insertOrIgnore([
            'role_id' => 3, // Shipper
            'username' => 'shipper_demo',
            'email' => 'shipper@mail.com',
            'password' => Hash::make('123456'),
            'point' => 0,
        ]);

        $this->call([
            CustomerCatalogSeeder::class,
            BannerSeeder::class,
        ]);

        $this->syncPostgresSequences();
    }

    /**
     * Synchronize PostgreSQL SERIAL/BIGSERIAL sequences after explicit-ID inserts.
     */
    private function syncPostgresSequences(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $tables = [
            'roles' => 'role_id',
            'sizes' => 'size_id',
            'statuses' => 'status_id',
            'product_categories' => 'category_id',
            'addon_categories' => 'category_id',
            'payment_methods' => 'payment_id',
            'combos' => 'combo_id',
            'accounts' => 'account_id',
            'shipping_infos' => 'info_id',
            'products' => 'product_id',
            'product_sizes' => 'product_size_id',
            'add_ons' => 'addon_id',
            'combo_details' => 'combo_detail_id',
            'banners' => 'banner_id',
            'orders' => 'order_id',
            'order_details' => 'order_detail_id',
            'order_statuses' => 'order_status_id',
        ];

        foreach ($tables as $table => $pk) {
            DB::statement(
                "SELECT setval(pg_get_serial_sequence('{$table}', '{$pk}'), COALESCE((SELECT MAX({$pk}) FROM {$table}), 1), true)"
            );
        }
    }
}
