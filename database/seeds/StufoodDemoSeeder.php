<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Services\ProductService;
use App\Support\FoodListingRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Explicit, local-only demo data; deliberately excluded from DatabaseSeeder. */
class StufoodDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Stufood demo data is restricted to local/testing environments.');
        }
        $password = getenv('STUFOOD_DEMO_PASSWORD');
        if (!$password || strlen($password) < 12) {
            throw new \RuntimeException('Set STUFOOD_DEMO_PASSWORD to at least 12 characters.');
        }

        $user = DB::transaction(function () use ($password) {
            $email = 'stufood.demo@example.test';
            $user = User::where('email', $email)->first();
            if ($user && ($user->user_type !== 'seller' || !$user->shop || $user->shop->slug !== 'stufood-demo-kitchen' || $user->shop->business_category !== 'food')) {
                throw new \RuntimeException('Demo email belongs to another account; refusing to modify it.');
            }
            if (!$user) {
                $user = new User;
                $user->forceFill(['name' => 'Stufood Demo Seller', 'email' => $email,
                    'user_type' => 'seller', 'password' => Hash::make($password),
                    'email_verified_at' => now(), 'banned' => 0])->save();
                $shop = new Shop;
                $shop->forceFill(['user_id' => $user->id, 'name' => 'Stufood Demo Kitchen',
                    'slug' => 'stufood-demo-kitchen', 'business_category' => 'food',
                    'student_status' => 'non_student', 'school_id' => null,
                    'address' => 'Demo campus pickup point (test data)',
                    'registration_approval' => 1, 'verification_status' => 0,
                    'product_upload_limit' => 100, 'cash_on_delivery_status' => 1,
                    'business_info' => json_encode(['demo_seed' => true, 'food_settings' => [
                        'accepting_orders' => true, 'min_order' => 0,
                    ]])])->save();
            }

            $category = Category::whereRaw('LOWER(name) = ?', ['food'])->first()
                ?? Category::where('slug', 'stufood-demo-meals')->first();
            if (!$category) {
                $category = new Category;
                $category->forceFill(['name' => 'Food', 'slug' => 'stufood-demo-meals', 'parent_id' => 0, 'listing_type' => 'food'])->save();
            }
            if ($category->listing_type !== 'food') {
                $category->listing_type = 'food';
                $category->save();
            }
            $menu = [
                ['Jollof Rice and Chicken', 3500, 40, 'Rice, tomato, peppers, chicken', 'available'],
                ['Fried Rice and Turkey', 4500, 25, 'Rice, vegetables, turkey', 'available'],
                ['Amala and Ewedu', 2500, 30, 'Yam flour, jute leaves, beef', 'available'],
                ['Beans and Plantain', 2000, 35, 'Beans, plantain, palm oil', 'available'],
                ['Chicken Shawarma', 3000, 20, 'Flatbread, chicken, cabbage, mayonnaise', 'available'],
                ['Zobo Drink', 700, 999999, 'Hibiscus, ginger, pineapple', 'unlimited'],
                ['Small Chops Box', 2500, 0, 'Samosa, spring roll, puff puff', 'sold_out'],
                ['Breakfast Omelette', 1800, 15, 'Eggs, peppers, onion', 'scheduled'],
            ];
            foreach ($menu as [$name, $price, $qty, $ingredients, $scenario]) {
                $meta = [
                    'short_description' => $name.' — Stufood test menu', 'ingredients' => $ingredients,
                    'availability_mode' => $scenario === 'scheduled' ? 'scheduled' : 'always',
                    'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
                    'time_slots' => $scenario === 'scheduled' ? [['start' => '07:00', 'end' => '11:00']] : [],
                    'stock_mode' => $scenario === 'unlimited' ? 'unlimited' : 'limited',
                    'delivery_options' => ['pickup', 'delivery'], 'prep_time_value' => 20,
                    'prep_time_unit' => 'minutes', 'auto_time_based' => true, 'auto_stock_based' => true,
                    'manual_override' => 'auto', 'handling_tags' => [$scenario === 'unlimited' ? 'liquid' : 'hot'],
                    'sizes' => [['name' => 'Regular', 'price' => $price], ['name' => 'Large', 'price' => $price + 1000]],
                    'addons' => [['name' => 'Extra portion', 'price' => 500]],
                    'combo_deals' => [], 'special_instructions' => 'Demo food; no real fulfilment.',
                ];
                Validator::make(['food_meta' => $meta], FoodListingRules::rules())->validate();
                $slug = 'stufood-demo-'.Str::slug($name);
                $product = Product::without(['product_translations', 'taxes', 'thumbnail', 'school'])
                    ->where('slug', $slug)->first() ?? new Product;
                if ($product->exists && ((int) $product->user_id !== (int) $user->id || $product->listing_type !== 'food')) {
                    throw new \RuntimeException('Demo slug belongs to another listing.');
                }
                $product->forceFill(['name' => $name, 'slug' => $slug, 'user_id' => $user->id,
                    'added_by' => 'seller', 'category_id' => $category->id, 'listing_type' => 'food',
                    'unit_price' => $price, 'unit' => 'portion', 'min_qty' => 1,
                    'description' => $meta['short_description'], 'published' => 1, 'approved' => 1,
                    'cash_on_delivery' => 1, 'current_stock' => $qty, 'variant_product' => 0,
                    'food_meta' => app(ProductService::class)->normalizeFoodMeta($meta, 'food')])->save();
                $product->stocks()->updateOrCreate(['variant' => ''], ['price' => $price, 'qty' => $qty, 'sku' => $slug]);
                $product->categories()->syncWithoutDetaching([$category->id]);
                $product->product_translations()->updateOrCreate(['lang' => 'en'], [
                    'name' => $name, 'unit' => 'portion', 'description' => $meta['short_description'],
                ]);
            }
            return $user;
        });
        $this->command?->info('Seeded 8 food listings for '.$user->email.' (seller ID '.$user->id.'). Existing demo passwords are preserved.');
    }
}
