<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The current known offer for a retailer listing. */
class RetailerOffer extends Model
{
    use HasFactory;

    public const VERIFICATION_STATUSES = ['verified', 'reported', 'unverified', 'expired', 'unavailable'];

    public const TAGS = ['clearance', 'flash_sale', 'seasonal_sale', 'loyalty', 'first_time', 'membership', 'bundle', 'free_gift'];

    protected $fillable = [
        'retailer_product_id', 'product_id', 'retailer_id', 'retailer_location_id', 'price', 'original_price', 'currency',
        'source_price', 'source_currency', 'exchange_rate', 'shipping_cost', 'availability', 'condition', 'variant_label',
        'is_online', 'is_in_store', 'pickup_available', 'same_day_delivery', 'ships_internationally', 'tags',
        'verification_status', 'starts_at', 'expires_at', 'discovered_at', 'last_verified_at', 'last_price_change_at',
        'previous_price', 'source_provider', 'is_demo',
    ];

    protected $casts = [
        'price' => 'decimal:2', 'original_price' => 'decimal:2', 'source_price' => 'decimal:2', 'shipping_cost' => 'decimal:2',
        'previous_price' => 'decimal:2', 'exchange_rate' => 'float', 'is_online' => 'boolean', 'is_in_store' => 'boolean',
        'pickup_available' => 'boolean', 'same_day_delivery' => 'boolean', 'ships_internationally' => 'boolean',
        'tags' => 'array', 'starts_at' => 'datetime', 'expires_at' => 'datetime', 'discovered_at' => 'datetime',
        'last_verified_at' => 'datetime', 'last_price_change_at' => 'datetime', 'is_demo' => 'boolean',
    ];

    public function retailerProduct(): BelongsTo
    {
        return $this->belongsTo(RetailerProduct::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(RetailerLocation::class, 'retailer_location_id');
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(OfferReport::class, 'reportable');
    }

    public function isPurchasable(): bool
    {
        return ! in_array($this->availability, ['out_of_stock'], true)
            && ! in_array($this->verification_status, ['expired', 'unavailable'], true)
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Whether the observation is fresh enough to be trusted, per config('deals.freshness_hours'). */
    public function isFresh(): bool
    {
        return $this->last_verified_at !== null
            && $this->last_verified_at->gt(now()->subHours((int) config('deals.freshness_hours', 72)));
    }
}
