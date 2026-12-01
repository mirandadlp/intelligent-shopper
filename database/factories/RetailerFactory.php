<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class RetailerFactory extends Factory
{
    public function definition(): array
    {
        $domain = Str::lower(Str::random(8)).'.test';

        return [
            'name' => fake()->company(), 'slug' => Str::slug($domain), 'domain' => $domain, 'country_code' => 'US',
            'currency' => 'USD', 'is_authorized' => true, 'has_online' => true, 'is_active' => true,
            'free_shipping_threshold' => null, 'standard_shipping_cost' => null,
        ];
    }
}
