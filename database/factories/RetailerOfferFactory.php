<?php

namespace Database\Factories;

use App\Models\RetailerProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

class RetailerOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'retailer_product_id' => RetailerProduct::factory(),
            'product_id' => fn (array $a) => RetailerProduct::find($a['retailer_product_id'])->product_id,
            'retailer_id' => fn (array $a) => RetailerProduct::find($a['retailer_product_id'])->retailer_id,
            'price' => 100, 'original_price' => null, 'currency' => 'USD', 'shipping_cost' => 0, 'availability' => 'in_stock',
            'condition' => 'new', 'is_online' => true, 'verification_status' => 'verified', 'source_provider' => 'demo',
            'discovered_at' => now(), 'last_verified_at' => now(),
        ];
    }
}
