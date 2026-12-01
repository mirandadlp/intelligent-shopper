<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->words(3, true)).' '.Str::random(4);

        return [
            'name' => $name, 'fingerprint' => Product::makeFingerprint($name.Str::random(8)), 'reference_currency' => 'USD',
            'availability' => 'unknown', 'monitoring_frequency' => 'daily', 'monitoring_status' => 'pending',
        ];
    }
}
