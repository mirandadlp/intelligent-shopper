<?php

namespace Database\Factories;

use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

class PriceAlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'wishlist_item_id' => WishlistItem::factory(),
            'user_id' => fn (array $a) => WishlistItem::find($a['wishlist_item_id'])->user_id,
            'type' => 'target_price', 'threshold_price' => 50, 'is_active' => true,
        ];
    }
}
