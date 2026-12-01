<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class WishlistFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'name' => ucfirst(fake()->unique()->word())];
    }
}
