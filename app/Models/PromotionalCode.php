<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PromotionalCode extends Model
{
    use HasFactory;

    protected $fillable = [
        'retailer_id', 'code', 'title', 'discount_type', 'discount_value', 'currency', 'max_discount', 'min_purchase', 'scope',
        'eligible_category_ids', 'eligible_brand_ids', 'eligible_product_ids', 'excluded_brand_ids', 'excluded_product_ids',
        'excluded_category_ids', 'restrictions', 'countries', 'stackable', 'requires_membership', 'first_time_customer_only',
        'excludes_sale_items', 'starts_at', 'expires_at', 'verification_status', 'report_count', 'source', 'source_url',
        'last_checked_at', 'is_demo',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2', 'max_discount' => 'decimal:2', 'min_purchase' => 'decimal:2',
        'eligible_category_ids' => 'array', 'eligible_brand_ids' => 'array', 'eligible_product_ids' => 'array',
        'excluded_brand_ids' => 'array', 'excluded_product_ids' => 'array', 'excluded_category_ids' => 'array',
        'countries' => 'array', 'stackable' => 'boolean', 'requires_membership' => 'boolean',
        'first_time_customer_only' => 'boolean', 'excludes_sale_items' => 'boolean', 'starts_at' => 'datetime',
        'expires_at' => 'datetime', 'last_checked_at' => 'datetime', 'is_demo' => 'boolean',
    ];

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(OfferReport::class, 'reportable');
    }

    /** Codes that are currently usable (not expired, started, not marked unavailable). */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNotIn('verification_status', ['expired', 'unavailable'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()));
    }

    public function describeDiscount(): string
    {
        return match ($this->discount_type) {
            'percent' => rtrim(rtrim(number_format((float) $this->discount_value, 2), '0'), '.').'% off',
            'fixed' => $this->currency.' '.number_format((float) $this->discount_value, 2).' off',
            'free_shipping' => 'Free shipping',
            default => 'Discount',
        };
    }
}
