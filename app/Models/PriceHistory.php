<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single timestamped price observation. Never generated synthetically for real products. */
class PriceHistory extends Model
{
    use HasFactory;

    protected $table = 'price_history';

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'retailer_product_id', 'retailer_id', 'price', 'original_price', 'shipping_cost',
        'currency', 'source_price', 'source_currency', 'exchange_rate', 'availability', 'source', 'is_demo', 'observed_at'];

    protected $casts = [
        'price' => 'decimal:2', 'original_price' => 'decimal:2', 'shipping_cost' => 'decimal:2', 'source_price' => 'decimal:2',
        'exchange_rate' => 'float', 'is_demo' => 'boolean', 'observed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function retailerProduct(): BelongsTo
    {
        return $this->belongsTo(RetailerProduct::class);
    }
}
