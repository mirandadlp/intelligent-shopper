<?php

namespace Database\Factories;

use App\Models\Retailer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PromotionalCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'retailer_id' => Retailer::factory(), 'code' => Str::upper(Str::random(8)), 'discount_type' => 'percent',
            'discount_value' => 10, 'currency' => 'USD', 'scope' => 'sitewide', 'verification_status' => 'verified',
            'stackable' => false,
        ];
    }
}
