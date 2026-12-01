<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A product listing at a specific retailer (one URL / listing id). */
class RetailerProduct extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'product_variant_id', 'retailer_id', 'external_id', 'url', 'title',
        'source_provider', 'match_confidence', 'match_status', 'match_notes', 'is_active', 'last_checked_at', 'last_error'];

    protected $casts = ['is_active' => 'boolean', 'last_checked_at' => 'datetime', 'match_confidence' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function offer(): HasOne
    {
        return $this->hasOne(RetailerOffer::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class);
    }
}
