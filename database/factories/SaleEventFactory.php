<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SaleEventFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Sale '.fake()->word(), 'type' => 'seasonal', 'is_confirmed' => false,
            'starts_on' => now()->addDays(5)->toDateString(), 'ends_on' => now()->addDays(7)->toDateString()];
    }
}
