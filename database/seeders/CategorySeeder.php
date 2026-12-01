<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public const TREE = [
        'Fashion and apparel' => ['icon' => 'bag', 'children' => ['Dresses', 'Tops', 'Outerwear', 'Denim', 'Activewear']],
        'Shoes' => ['icon' => 'boot', 'children' => ['Sneakers', 'Boots', 'Sandals', 'Running shoes']],
        'Handbags and accessories' => ['icon' => 'handbag', 'children' => ['Handbags', 'Wallets', 'Sunglasses', 'Belts']],
        'Jewelry and watches' => ['icon' => 'gem', 'children' => ['Watches', 'Necklaces', 'Rings', 'Earrings']],
        'Beauty and skincare' => ['icon' => 'droplet', 'children' => ['Skincare', 'Makeup', 'Haircare']],
        'Fragrance' => ['icon' => 'flower1', 'children' => ['Perfume', 'Cologne']],
        'Health and wellness' => ['icon' => 'heart-pulse', 'children' => ['Supplements', 'Personal care']],
        'Fitness equipment' => ['icon' => 'bicycle', 'children' => ['Weights', 'Cardio', 'Yoga']],
        'Home and living' => ['icon' => 'house', 'children' => ['Bedding', 'Bath', 'Decor', 'Lighting']],
        'Furniture' => ['icon' => 'lamp', 'children' => ['Living room', 'Bedroom', 'Office', 'Outdoor']],
        'Candles and home fragrance' => ['icon' => 'fire', 'children' => ['Candles', 'Diffusers']],
        'Kitchen and appliances' => ['icon' => 'cup-hot', 'children' => ['Cookware', 'Small appliances', 'Coffee']],
        'Electronics' => ['icon' => 'headphones', 'children' => ['Audio', 'TV and video', 'Cameras', 'Gaming']],
        'Computers and accessories' => ['icon' => 'laptop', 'children' => ['Laptops', 'Monitors', 'Peripherals']],
        'Smartphones and wearables' => ['icon' => 'phone', 'children' => ['Smartphones', 'Smartwatches', 'Phone accessories']],
        'Software and subscriptions' => ['icon' => 'window', 'children' => []],
        'Books and education' => ['icon' => 'book', 'children' => ['Books', 'Courses']],
        'Travel accessories' => ['icon' => 'suitcase', 'children' => ['Luggage', 'Travel gear']],
        'Pet products' => ['icon' => 'piggy-bank', 'children' => []],
        'Automotive accessories' => ['icon' => 'car-front', 'children' => []],
        'Luxury goods' => ['icon' => 'stars', 'children' => []],
        'Gifts' => ['icon' => 'gift', 'children' => []],
        'Other' => ['icon' => 'three-dots', 'children' => []],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::TREE as $name => $def) {
            $parent = Category::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'icon' => $def['icon'], 'sort_order' => $order++]);
            foreach ($def['children'] as $i => $child) {
                Category::updateOrCreate(['slug' => Str::slug($name.' '.$child)], ['name' => $child, 'parent_id' => $parent->id, 'sort_order' => $i]);
            }
        }
    }
}
