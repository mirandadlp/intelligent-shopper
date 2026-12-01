<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WishlistItem extends Model
{
    use HasFactory;

    public const STATUSES = ['active', 'paused', 'purchased'];

    protected $fillable = [
        'user_id', 'wishlist_id', 'product_id', 'product_variant_id', 'preferred_size', 'preferred_color',
        'preferred_condition', 'quantity', 'known_price', 'target_price', 'max_price', 'currency',
        'desired_purchase_date', 'preferred_retailer_ids', 'country_code', 'source_url', 'notes',
        'monitoring_frequency', 'status', 'best_offer_id', 'best_price', 'best_checkout_price', 'best_effective_price',
        'best_cashback_amount', 'best_cashback_rate', 'reference_price', 'discount_pct', 'savings_amount',
        'target_gap_pct', 'has_promo_code', 'has_free_shipping', 'deal_indicator', 'recommendation',
        'recommendation_reason', 'evaluated_at', 'purchased_at',
    ];

    protected $casts = [
        'known_price' => 'decimal:2', 'target_price' => 'decimal:2', 'max_price' => 'decimal:2',
        'best_price' => 'decimal:2', 'best_checkout_price' => 'decimal:2', 'best_effective_price' => 'decimal:2',
        'best_cashback_amount' => 'decimal:2', 'best_cashback_rate' => 'decimal:2', 'reference_price' => 'decimal:2',
        'discount_pct' => 'decimal:2', 'savings_amount' => 'decimal:2', 'target_gap_pct' => 'decimal:2',
        'desired_purchase_date' => 'date', 'preferred_retailer_ids' => 'array', 'has_promo_code' => 'boolean',
        'has_free_shipping' => 'boolean', 'evaluated_at' => 'datetime', 'purchased_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function bestOffer(): BelongsTo
    {
        return $this->belongsTo(RetailerOffer::class, 'best_offer_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(PriceAlert::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isBelowTarget(): bool
    {
        return $this->target_price !== null && $this->best_checkout_price !== null
            && (float) $this->best_checkout_price <= (float) $this->target_price;
    }
}
