<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Purchase extends Model
{
    protected $fillable = ['user_id', 'wishlist_item_id', 'product_id', 'retailer_id', 'price_paid', 'currency',
        'reference_price', 'savings_amount', 'promo_code_used', 'cashback_expected', 'purchased_on', 'notes'];

    protected $casts = ['price_paid' => 'decimal:2', 'reference_price' => 'decimal:2', 'savings_amount' => 'decimal:2',
        'cashback_expected' => 'decimal:2', 'purchased_on' => 'date'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }
}
