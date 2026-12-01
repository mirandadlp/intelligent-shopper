<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceAlert extends Model
{
    use HasFactory;

    public const TYPES = ['target_price', 'percent_drop', 'restock', 'any_drop'];

    protected $fillable = ['user_id', 'wishlist_item_id', 'type', 'threshold_price', 'threshold_pct', 'is_active',
        'last_triggered_at', 'last_triggered_price'];

    protected $casts = ['threshold_price' => 'decimal:2', 'threshold_pct' => 'decimal:2', 'is_active' => 'boolean',
        'last_triggered_at' => 'datetime', 'last_triggered_price' => 'decimal:2'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wishlistItem(): BelongsTo
    {
        return $this->belongsTo(WishlistItem::class);
    }
}
