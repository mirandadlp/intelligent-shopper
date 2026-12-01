<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleEvent extends Model
{
    use HasFactory;

    public const TYPES = ['seasonal', 'retailer_promotion', 'brand_promotion', 'clearance', 'user_deadline'];

    protected $fillable = ['user_id', 'retailer_id', 'category_id', 'wishlist_item_id', 'name', 'type', 'is_confirmed',
        'starts_on', 'ends_on', 'discount_summary', 'description', 'source_url', 'is_demo'];

    protected $casts = ['is_confirmed' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date', 'is_demo' => 'boolean'];

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wishlistItem(): BelongsTo
    {
        return $this->belongsTo(WishlistItem::class);
    }

    /** Public events plus the given user's private deadlines. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->when($user, fn ($q) => $q->orWhere('user_id', $user->id)));
    }
}
