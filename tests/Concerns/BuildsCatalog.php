<?php

namespace Tests\Concerns;

use App\Models\Product;
use App\Models\Retailer;
use App\Models\RetailerOffer;
use App\Models\RetailerProduct;
use App\Models\User;
use App\Models\WishlistItem;

trait BuildsCatalog
{
    protected function makeOffer(float $price, array $offer = [], array $retailer = [], ?Product $product = null, array $listing = []): RetailerOffer
    {
        $product ??= Product::factory()->create();
        $r = Retailer::factory()->create($retailer);
        $rp = RetailerProduct::factory()->create(array_merge(['product_id' => $product->id, 'retailer_id' => $r->id], $listing));

        return RetailerOffer::factory()->create(array_merge([
            'retailer_product_id' => $rp->id, 'product_id' => $product->id, 'retailer_id' => $r->id, 'price' => $price,
        ], $offer))->load('retailer', 'retailerProduct', 'product');
    }

    protected function makeItem(?User $user = null, ?Product $product = null, array $attrs = []): WishlistItem
    {
        return WishlistItem::factory()->create(array_merge([
            'user_id' => ($user ?? User::factory()->create())->id,
            'product_id' => ($product ?? Product::factory()->create())->id,
        ], $attrs));
    }
}
