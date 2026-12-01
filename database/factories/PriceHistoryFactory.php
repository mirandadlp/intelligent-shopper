<?php

namespace Database\Factories;

use App\Models\RetailerProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

class PriceHistoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'retailer_product_id' => RetailerProduct::factory(),
            'product_id' => fn (array $a) => RetailerProduct::find($a['retailer_product_id'])->product_id,
            'retailer_id' => fn (array $a) => RetailerProduct::find($a['retailer_product_id'])->retailer_id,
            'price' => 100, 'currency' => 'USD', 'availability' => 'in_stock', 'source' => 'test', 'observed_at' => now(),
        ];
    }
}
