<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Retailer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class RetailerProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(), 'retailer_id' => Retailer::factory(), 'external_id' => 'ext:'.Str::random(12),
            'url' => 'https://shop.example.com/p/'.Str::random(6), 'source_provider' => 'demo', 'match_status' => 'matched',
            'match_confidence' => 1, 'is_active' => true,
        ];
    }
}
