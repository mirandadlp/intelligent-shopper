<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class WishlistItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(), 'product_id' => Product::factory(), 'quantity' => 1, 'currency' => 'USD',
            'country_code' => 'US', 'monitoring_frequency' => 'daily', 'status' => 'active', 'preferred_condition' => 'new',
        ];
    }
}
