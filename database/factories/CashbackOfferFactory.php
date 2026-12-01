<?php

namespace Database\Factories;

use App\Models\CashbackProvider;
use App\Models\Retailer;
use Illuminate\Database\Eloquent\Factories\Factory;

class CashbackOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cashback_provider_id' => CashbackProvider::factory(), 'retailer_id' => Retailer::factory(), 'rate_type' => 'percent',
            'rate' => 5, 'currency' => 'USD', 'verification_status' => 'verified',
        ];
    }
}
