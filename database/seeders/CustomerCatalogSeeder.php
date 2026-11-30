<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CustomerCatalogSeeder extends Seeder
{
    /**
     * Seed product categories, sizes, add-ons, products, combos, and sample customer data.
     */
    public function run(): void
    {
        DB::table('product_categories')->insertOrIgnore([
            ['category_id' => 1, 'category_name' => 'Burgers'],
            ['category_id' => 2, 'category_name' => 'Crispy Chicken'],
            ['category_id' => 3, 'category_name' => 'Artisan Pizza'],
            ['category_id' => 4, 'category_name' => 'Sides & Extras'],
            ['category_id' => 5, 'category_name' => 'Beverages'],
        ]);

        DB::table('addon_categories')->insertOrIgnore([
            ['category_id' => 1, 'category_name' => 'Extra Cheese & Dairy'],
            ['category_id' => 2, 'category_name' => 'Premium Meats'],
            ['category_id' => 3, 'category_name' => 'Toppings & Pickles'],
            ['category_id' => 4, 'category_name' => 'Signature Dipping Sauces'],
        ]);

        DB::table('sizes')->insertOrIgnore([
            ['size_id' => 1, 'size_name' => 'Small'],
            ['size_id' => 2, 'size_name' => 'Medium'],
            ['size_id' => 3, 'size_name' => 'Large'],
        ]);

        DB::table('add_ons')->insertOrIgnore([
            [
                'addon_id' => 1,
                'category_id' => 1,
                'addon_name' => 'Melted Cheddar Cheese',
                'price' => 1.25,
                'image' => 'https://images.unsplash.com/photo-1618164435735-413d3b066c9a?auto=format&fit=crop&w=400&q=80',
                'description' => 'Rich aged sharp cheddar melted over hot patties',
            ],
            [
                'addon_id' => 2,
                'category_id' => 2,
                'addon_name' => 'Crispy Bacon Strips (2pcs)',
                'price' => 1.80,
                'image' => 'https://images.unsplash.com/photo-1528607929212-2636ec44253e?auto=format&fit=crop&w=400&q=80',
                'description' => 'Applewood smoked crispy streaky bacon',
            ],
            [
                'addon_id' => 3,
                'category_id' => 3,
                'addon_name' => 'Spicy Jalapeno Slices',
                'price' => 0.95,
                'image' => 'https://images.unsplash.com/photo-1583119022894-919a68a3d0e3?auto=format&fit=crop&w=400&q=80',
                'description' => 'Pickled fiery green jalapeno pepper rings',
            ],
            [
                'addon_id' => 4,
                'category_id' => 4,
                'addon_name' => 'Smoky Garlic Mayo Dip',
                'price' => 0.85,
                'image' => 'https://images.unsplash.com/photo-1472476443507-c7a5948772fc?auto=format&fit=crop&w=400&q=80',
                'description' => 'House-made roasted garlic & smoky paprika aioli',
            ],
            [
                'addon_id' => 5,
                'category_id' => 1,
                'addon_name' => 'Mozzarella Cheese Pull',
                'price' => 1.50,
                'image' => 'https://images.unsplash.com/photo-1552767059-ce182ead6c1b?auto=format&fit=crop&w=400&q=80',
                'description' => 'Extra stretchy premium whole-milk mozzarella',
            ],
            [
                'addon_id' => 6,
                'category_id' => 4,
                'addon_name' => 'Nashville Fiery Chili Oil Dip',
                'price' => 1.10,
                'image' => 'https://images.unsplash.com/photo-1563379926898-05f4575a45d8?auto=format&fit=crop&w=400&q=80',
                'description' => 'Extra hot cayenne & brown sugar dipping glaze',
            ],
        ]);

        DB::table('products')->insertOrIgnore([
            [
                'product_id' => 1,
                'category_id' => 1,
                'product_name' => 'Firecracker Jalapeno Beef Smash',
                'description' => 'Double Angus smash patties, pepper jack cheese, crispy onions & spicy firecracker chili mayo.',
                'image' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'spicy',
                'review_count' => 184,
                'total_rating' => 902,
            ],
            [
                'product_id' => 2,
                'category_id' => 1,
                'product_name' => 'Smoky Bacon & Cheddar Supreme',
                'description' => 'Charbroiled beef patty, melted sharp cheddar, applewood smoked bacon & BBQ drizzle.',
                'image' => 'https://images.unsplash.com/photo-1586190848861-99aa4a171e90?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'hot',
                'review_count' => 142,
                'total_rating' => 682,
            ],
            [
                'product_id' => 3,
                'category_id' => 2,
                'product_name' => 'Nashville Hot Crispy Chicken Bucket',
                'description' => 'Extra crunchy fresh chicken marinated in spiced buttermilk and dipped in fiery cayenne oil.',
                'image' => 'https://images.unsplash.com/photo-1626645738196-c2a7c87a8f58?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'spicy',
                'review_count' => 310,
                'total_rating' => 1550,
            ],
            [
                'product_id' => 4,
                'category_id' => 3,
                'product_name' => 'Signature Pepperoni & Basil Pizza',
                'description' => 'Hand-tossed dough, slow-simmered tomato passata, double layered pepperoni & basil leaves.',
                'image' => 'https://images.unsplash.com/photo-1604382354936-07c5d9983bd3?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'hot',
                'review_count' => 220,
                'total_rating' => 1078,
            ],
            [
                'product_id' => 5,
                'category_id' => 4,
                'product_name' => 'Loaded Cheesy Bacon Waffle Fries',
                'description' => 'Crispy lattice cut potatoes drenched in warm cheddar cheese sauce & real bacon crumbles.',
                'image' => 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'veggie',
                'review_count' => 98,
                'total_rating' => 461,
            ],
            [
                'product_id' => 6,
                'category_id' => 5,
                'product_name' => 'Salted Caramel Vanilla Shake',
                'description' => 'Hand-spun whole milk ice cream blend topped with fluffy whipped cream & sea salt caramel drizzle.',
                'image' => 'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'veggie',
                'review_count' => 115,
                'total_rating' => 552,
            ],
            [
                'product_id' => 7,
                'category_id' => 2,
                'product_name' => 'Korean Honey Garlic Glazed Wings',
                'description' => 'Double-fried chicken wings coated in sticky sweet soy, roasted garlic & toasted sesame seeds.',
                'image' => 'https://images.unsplash.com/photo-1567620832903-9fc6debc209f?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'hot',
                'review_count' => 176,
                'total_rating' => 862,
            ],
            [
                'product_id' => 8,
                'category_id' => 3,
                'product_name' => 'BBQ Grilled Chicken & Corn Pizza',
                'description' => 'Smoky hickory BBQ sauce base, tender grilled chicken breast, sweet corn, red onions & mozzarella.',
                'image' => 'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=800&q=80',
                'status' => 'AVAILABLE',
                'tag' => 'hot',
                'review_count' => 134,
                'total_rating' => 643,
            ],
        ]);

        DB::table('product_sizes')->insertOrIgnore([
            ['product_size_id' => 1, 'size_id' => 1, 'product_id' => 1, 'price' => 8.99],
            ['product_size_id' => 2, 'size_id' => 2, 'product_id' => 1, 'price' => 11.49],
            ['product_size_id' => 3, 'size_id' => 3, 'product_id' => 1, 'price' => 13.99],
            ['product_size_id' => 4, 'size_id' => 1, 'product_id' => 2, 'price' => 9.49],
            ['product_size_id' => 5, 'size_id' => 2, 'product_id' => 2, 'price' => 12.20],
            ['product_size_id' => 6, 'size_id' => 1, 'product_id' => 3, 'price' => 7.99],
            ['product_size_id' => 7, 'size_id' => 2, 'product_id' => 3, 'price' => 14.50],
            ['product_size_id' => 8, 'size_id' => 3, 'product_id' => 3, 'price' => 22.99],
            ['product_size_id' => 9, 'size_id' => 1, 'product_id' => 4, 'price' => 10.99],
            ['product_size_id' => 10, 'size_id' => 2, 'product_id' => 4, 'price' => 15.99],
            ['product_size_id' => 11, 'size_id' => 3, 'product_id' => 4, 'price' => 19.99],
            ['product_size_id' => 12, 'size_id' => 1, 'product_id' => 5, 'price' => 4.99],
            ['product_size_id' => 13, 'size_id' => 2, 'product_id' => 5, 'price' => 6.99],
            ['product_size_id' => 14, 'size_id' => 1, 'product_id' => 6, 'price' => 3.99],
            ['product_size_id' => 15, 'size_id' => 2, 'product_id' => 6, 'price' => 4.99],
            ['product_size_id' => 16, 'size_id' => 1, 'product_id' => 7, 'price' => 8.50],
            ['product_size_id' => 17, 'size_id' => 2, 'product_id' => 7, 'price' => 15.80],
            ['product_size_id' => 18, 'size_id' => 1, 'product_id' => 8, 'price' => 11.49],
            ['product_size_id' => 19, 'size_id' => 2, 'product_id' => 8, 'price' => 16.49],
        ]);

        DB::table('product_addons')->insertOrIgnore([
            ['product_addon_id' => 1, 'product_id' => 1, 'addon_id' => 1],
            ['product_addon_id' => 2, 'product_id' => 1, 'addon_id' => 2],
            ['product_addon_id' => 3, 'product_id' => 1, 'addon_id' => 3],
            ['product_addon_id' => 4, 'product_id' => 1, 'addon_id' => 4],
            ['product_addon_id' => 5, 'product_id' => 2, 'addon_id' => 1],
            ['product_addon_id' => 6, 'product_id' => 2, 'addon_id' => 2],
            ['product_addon_id' => 7, 'product_id' => 2, 'addon_id' => 4],
            ['product_addon_id' => 8, 'product_id' => 3, 'addon_id' => 4],
            ['product_addon_id' => 9, 'product_id' => 3, 'addon_id' => 6],
            ['product_addon_id' => 10, 'product_id' => 4, 'addon_id' => 3],
            ['product_addon_id' => 11, 'product_id' => 4, 'addon_id' => 5],
            ['product_addon_id' => 12, 'product_id' => 5, 'addon_id' => 1],
            ['product_addon_id' => 13, 'product_id' => 5, 'addon_id' => 2],
            ['product_addon_id' => 14, 'product_id' => 5, 'addon_id' => 4],
            ['product_addon_id' => 15, 'product_id' => 7, 'addon_id' => 4],
            ['product_addon_id' => 16, 'product_id' => 7, 'addon_id' => 6],
            ['product_addon_id' => 17, 'product_id' => 8, 'addon_id' => 3],
            ['product_addon_id' => 18, 'product_id' => 8, 'addon_id' => 5],
        ]);

        DB::table('combos')->insertOrIgnore([
            [
                'combo_id' => 1,
                'combo_name' => 'Ultimate Crunch Party Box',
                'price' => 24.99,
                'original_price' => 32.00,
                'image' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=800&q=80',
                'description' => '2 Crispy Spicy Burgers + 4 Pcs Hot Wings + 1 XL Waffle Fries + 2 Cold Cokes',
                'badge' => 'BEST SELLER',
                'tag' => 'hot',
                'status' => 'AVAILABLE',
                'review_count' => 245,
                'total_rating' => 1200,
            ],
            [
                'combo_id' => 2,
                'combo_name' => 'Double Smash Burger & Wings Deal',
                'price' => 18.50,
                'original_price' => 23.50,
                'image' => 'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=800&q=80',
                'description' => 'Double Angus Cheeseburger + 3 Crisp Tender Strips + Seasoned Curly Fries',
                'badge' => 'SAVER COMBO',
                'tag' => 'hot',
                'status' => 'AVAILABLE',
                'review_count' => 189,
                'total_rating' => 910,
            ],
            [
                'combo_id' => 3,
                'combo_name' => 'Family Pepperoni Feast',
                'price' => 22.00,
                'original_price' => 28.00,
                'image' => 'https://images.unsplash.com/photo-1534308983496-4fabb1a015ee?auto=format&fit=crop&w=800&q=80',
                'description' => '12" Pepperoni Passion Pizza + Cheesy Garlic Breadsticks + Dip Trio',
                'badge' => 'FAMILY SIZE',
                'tag' => 'veggie',
                'status' => 'AVAILABLE',
                'review_count' => 162,
                'total_rating' => 785,
            ],
            [
                'combo_id' => 4,
                'combo_name' => 'Late Night Gamer Fuel Box',
                'price' => 16.99,
                'original_price' => 21.50,
                'image' => 'https://images.unsplash.com/photo-1561758033-d89a9ad46330?auto=format&fit=crop&w=800&q=80',
                'description' => '1 Firecracker Smash Burger + 6 Pcs Korean Honey Wings + 1 Salted Caramel Shake',
                'badge' => 'NIGHT DEAL',
                'tag' => 'spicy',
                'status' => 'AVAILABLE',
                'review_count' => 118,
                'total_rating' => 578,
            ],
        ]);

        DB::table('combo_details')->insertOrIgnore([
            ['combo_detail_id' => 1, 'combo_id' => 1, 'product_size_id' => 2, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 2, 'combo_id' => 1, 'product_size_id' => 6, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 3, 'combo_id' => 1, 'product_size_id' => 13, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 4, 'combo_id' => 2, 'product_size_id' => 5, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 5, 'combo_id' => 2, 'product_size_id' => 6, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 6, 'combo_id' => 2, 'product_size_id' => 12, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 7, 'combo_id' => 3, 'product_size_id' => 10, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 8, 'combo_id' => 3, 'product_size_id' => 12, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 9, 'combo_id' => 4, 'product_size_id' => 1, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 10, 'combo_id' => 4, 'product_size_id' => 16, 'status' => 'AVAILABLE'],
            ['combo_detail_id' => 11, 'combo_id' => 4, 'product_size_id' => 14, 'status' => 'AVAILABLE'],
        ]);

        if (! DB::table('accounts')->where('email', 'customer@mail.com')->exists()) {
            $customerId = DB::table('accounts')->insertGetId([
                'role_id' => 1,
                'username' => 'customer',
                'email' => 'customer@mail.com',
                'password' => Hash::make('123456'),
                'point' => 300,
            ]);

            DB::table('shipping_infos')->insert([
                'account_id' => $customerId,
                'receiver_name' => 'Nguyen Van A',
                'phone_number' => '0901234567',
                'city' => 'Ho Chi Minh City',
                'district' => 'Thu Duc City',
                'address' => 'Quarter 6, Linh Trung Ward',
            ]);
        }
    }
}
