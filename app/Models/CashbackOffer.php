<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashbackOffer extends Model
{
    use HasFactory;

    protected $fillable = ['cashback_provider_id', 'retailer_id', 'rate_type', 'rate', 'previous_rate', 'max_cashback', 'currency',
        'requirements', 'exclusions', 'excluded_category_ids', 'excluded_brand_ids', 'requires_membership', 'new_members_only',
        'starts_at', 'expires_at', 'verification_status', 'source_url', 'last_verified_at', 'is_demo'];

    protected $casts = [
        'rate' => 'decimal:2', 'previous_rate' => 'decimal:2', 'max_cashback' => 'decimal:2',
        'excluded_category_ids' => 'array', 'excluded_brand_ids' => 'array', 'requires_membership' => 'boolean',
        'new_members_only' => 'boolean', 'starts_at' => 'datetime', 'expires_at' => 'datetime',
        'last_verified_at' => 'datetime', 'is_demo' => 'boolean',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(CashbackProvider::class, 'cashback_provider_id');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNotIn('verification_status', ['expired', 'unavailable'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()));
    }

    public function describeRate(): string
    {
        return $this->rate_type === 'percent'
            ? rtrim(rtrim(number_format((float) $this->rate, 2), '0'), '.').'%'
            : $this->currency.' '.number_format((float) $this->rate, 2);
    }
}
