<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BannerSeeder extends Seeder
{
    /**
     * Seed default homepage banner campaigns matching AdminSettingPage.
     */
    public function run(): void
    {
        $now = now();

        DB::table('banners')->insertOrIgnore([
            [
                'banner_id' => 1,
                'banner_title' => 'Spicy Angus Smash Burger Campaign',
                'is_active' => true,
                'source_type' => 'PRODUCT',
                'product_id' => 1,
                'product_size_id' => 1,
                'combo_id' => null,
                'hero_badge' => 'CRAVING REAL FAST FOOD?',
                'headline_main' => 'Hot, Sizzling',
                'headline_highlight' => 'Juicy Burgers',
                'headline_sub' => '& Wings',
                'description' => 'Fresh Angus beef patties smashed to perfection, crispy buttermilk fried chicken, and stone-baked pizza delivered piping hot to your doorstep.',
                'primary_cta_text' => 'Order Online Now',
                'primary_cta_link' => '#menu-section',
                'secondary_cta_text' => 'View Deals & Combos',
                'secondary_cta_link' => '#hot-combos',
                'delivery_subtext' => '25 Min Fast Delivery',
                'quality_subtext' => '100% Fresh Ingredients',
                'featured_badge' => 'Featured Today',
                'featured_name' => 'Firecracker Jalapeno Beef Smash',
                'image' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=1000&q=80',
                'price' => 8.99,
                'original_price' => 12.99,
                'tag' => 'spicy',
                'status' => 'AVAILABLE',
                'review_count' => 184,
                'total_rating' => 902,
                'top_promo_enabled' => true,
                'top_promo_text' => 'FREE DELIVERY ON ORDERS OVER $25.00 • EARN 10 REWARD POINTS PER $1 SPENT',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'banner_id' => 2,
                'banner_title' => 'Weekend Party Crunch Box Deal',
                'is_active' => false,
                'source_type' => 'COMBO',
                'product_id' => null,
                'product_size_id' => null,
                'combo_id' => 1,
                'hero_badge' => 'LIMITED TIME SUPER DEAL',
                'headline_main' => 'Crispy Golden',
                'headline_highlight' => 'Party Combo',
                'headline_sub' => 'Box',
                'description' => '2 Crispy Spicy Burgers + 4 Pcs Hot Wings + 1 XL Waffle Fries + 2 Cold Cokes. Share the ultimate crispy feast with your crew!',
                'primary_cta_text' => 'Order Combo Now',
                'primary_cta_link' => '#hot-combos',
                'secondary_cta_text' => 'Explore Full Menu',
                'secondary_cta_link' => '#menu-section',
                'delivery_subtext' => 'Free Delivery Over $25',
                'quality_subtext' => 'Hot & Fresh Guarantee',
                'featured_badge' => 'BEST SELLER',
                'featured_name' => 'Ultimate Crunch Party Box',
                'image' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=800&q=80',
                'price' => 24.99,
                'original_price' => 32.00,
                'tag' => 'hot',
                'status' => 'AVAILABLE',
                'review_count' => 245,
                'total_rating' => 1200,
                'top_promo_enabled' => true,
                'top_promo_text' => 'WEEKEND SPECIAL: SAVE 22% ON THE ULTIMATE CRUNCH PARTY BOX!',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'banner_id' => 3,
                'banner_title' => 'Artisan Pepperoni Pizza Feast',
                'is_active' => false,
                'source_type' => 'COMBO',
                'product_id' => null,
                'product_size_id' => null,
                'combo_id' => 3,
                'hero_badge' => 'ARTISAN STONE-BAKED',
                'headline_main' => 'Cheesy Melted',
                'headline_highlight' => 'Pepperoni Feast',
                'headline_sub' => 'Pizza',
                'description' => '12" Pepperoni Passion Pizza + Cheesy Garlic Breadsticks + Dip Trio. Hand-tossed fresh dough baked golden with premium mozzarella.',
                'primary_cta_text' => 'Grab Pizza Deal',
                'primary_cta_link' => '#hot-combos',
                'secondary_cta_text' => 'Customize Size',
                'secondary_cta_link' => '#menu-section',
                'delivery_subtext' => '25 Min Fast Delivery',
                'quality_subtext' => '100% Premium Mozzarella',
                'featured_badge' => 'FAMILY SIZE',
                'featured_name' => 'Family Pepperoni Feast',
                'image' => 'https://images.unsplash.com/photo-1534308983496-4fabb1a015ee?auto=format&fit=crop&w=800&q=80',
                'price' => 22.00,
                'original_price' => 28.00,
                'tag' => 'veggie',
                'status' => 'AVAILABLE',
                'review_count' => 162,
                'total_rating' => 785,
                'top_promo_enabled' => true,
                'top_promo_text' => 'ORDER ANY FAMILY PIZZA FEAST & GET FREE CHEESY GARLIC BREADSTICKS!',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }
}
