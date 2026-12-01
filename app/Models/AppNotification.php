<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** In-app notification. `dedupe_key` is unique per user to prevent duplicate alerts. */
class AppNotification extends Model
{
    protected $table = 'notifications';

    public const TYPES = [
        'price_drop' => 'Price drops',
        'target_reached' => 'Target price reached',
        'new_promo_code' => 'New promotional code',
        'cashback_increase' => 'Cashback increase',
        'restock' => 'Product restock',
        'new_offer' => 'New retailer offer',
        'upcoming_sale' => 'Upcoming sale',
        'expiring_promotion' => 'Expiring promotion',
        'lowest_recorded' => 'Lowest recorded price',
        'purchase_deadline' => 'Desired purchase deadline',
    ];

    protected $fillable = ['user_id', 'wishlist_item_id', 'type', 'title', 'body', 'data', 'action_url', 'dedupe_key',
        'severity', 'read_at', 'emailed_at', 'pending_digest'];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime', 'emailed_at' => 'datetime', 'pending_digest' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wishlistItem(): BelongsTo
    {
        return $this->belongsTo(WishlistItem::class);
    }
}
