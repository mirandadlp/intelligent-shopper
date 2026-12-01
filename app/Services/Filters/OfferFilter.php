<?php

namespace App\Services\Filters;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Filters current retailer offers for products in the user's wishlist (Best Offers page). */
class OfferFilter
{
    public const SORTS = [
        'price' => 'Lowest price',
        'discount' => 'Highest percentage discount',
        'savings' => 'Highest dollar savings',
        'updated' => 'Most recently verified',
        'discovered' => 'Recently discovered',
        'expiring' => 'Soonest expiring',
        'price_drop' => 'Largest recent price drop',
    ];

    public function __construct(protected WishlistFilter $wishlistFilter)
    {
    }

    public function apply(Builder $q, FilterInput $f, User $user): Builder
    {
        $prefs = $user->preferences();
        $productIds = $user->wishlistItems()->where('status', '!=', 'purchased')->pluck('product_id');
        $q->whereIn('retailer_offers.product_id', $productIds)
            ->whereHas('retailerProduct', fn ($r) => $r->where('is_active', true)->where('match_status', 'matched'));

        foreach ($this->wishlistFilter->offerConstraints($f, $user, $prefs) as $constraint) {
            $constraint($q);
        }

        $q->when($f->str('q'), fn ($q, $t) => $q->whereHas('product', fn ($p) => $p->where('name', 'like', '%'.$t.'%')));
        $q->when($f->num('price_min'), fn ($q, $v) => $q->where('price', '>=', $v));
        $q->when($f->num('price_max'), fn ($q, $v) => $q->where('price', '<=', $v));
        $q->when($f->num('discount_min'), fn ($q, $v) => $q->whereNotNull('original_price')
            ->whereRaw('(original_price - price) / original_price * 100 >= ?', [$v]));
        $q->when($f->num('savings_min'), fn ($q, $v) => $q->whereNotNull('original_price')->whereRaw('original_price - price >= ?', [$v]));
        $q->when($f->bool('free_shipping'), fn ($q) => $q->where(fn ($w) => $w->where('shipping_cost', 0)
            ->orWhereHas('retailer', fn ($r) => $r->whereNotNull('free_shipping_threshold')->whereColumn('free_shipping_threshold', '<=', 'retailer_offers.price'))));
        $q->when($f->list('availability'), fn ($q, $v) => $q->whereIn('availability', $v));
        $q->when($f->list('verification'), fn ($q, $v) => $q->whereIn('verification_status', $v));
        $q->when($f->bool('has_promo'), fn ($q) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('promotional_codes')
            ->whereColumn('promotional_codes.retailer_id', 'retailer_offers.retailer_id')
            ->whereNotIn('verification_status', ['expired', 'unavailable'])
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
        $q->when($f->bool('has_cashback'), fn ($q) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('cashback_offers')
            ->whereColumn('cashback_offers.retailer_id', 'retailer_offers.retailer_id')
            ->whereNotIn('verification_status', ['expired', 'unavailable'])
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
        $q->when($f->num('cashback_min'), fn ($q, $v) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('cashback_offers')
            ->whereColumn('cashback_offers.retailer_id', 'retailer_offers.retailer_id')->where('rate_type', 'percent')->where('rate', '>=', $v)));
        if ($categoryId = $f->int('category_id')) {
            $ids = Category::find($categoryId)?->selfAndDescendantIds() ?? [$categoryId];
            $q->whereHas('product', fn ($p) => $p->whereIn('category_id', $ids));
        }
        $q->when($f->ids('brand_ids'), fn ($q, $ids) => $q->whereHas('product', fn ($p) => $p->whereIn('brand_id', $ids)));
        if ($from = $f->date('discovered_from')) {
            $q->where('discovered_at', '>=', $from->startOfDay());
        }
        if ($to = $f->date('discovered_to')) {
            $q->where('discovered_at', '<=', $to->endOfDay());
        }
        if ($from = $f->date('checked_from')) {
            $q->where('last_verified_at', '>=', $from->startOfDay());
        }
        if ($to = $f->date('checked_to')) {
            $q->where('last_verified_at', '<=', $to->endOfDay());
        }
        if ($from = $f->date('changed_from')) {
            $q->where('last_price_change_at', '>=', $from->startOfDay());
        }
        if ($expiring = $f->oneOf('expiring', ['today', 'week'])) {
            $q->whereBetween('expires_at', [now(), $expiring === 'today' ? now()->endOfDay() : now()->addWeek()->endOfDay()]);
        }
        if ($f->bool('below_target')) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('wishlist_items')
                ->whereColumn('wishlist_items.product_id', 'retailer_offers.product_id')
                ->where('wishlist_items.user_id', $user->id)->whereNotNull('target_price')
                ->whereColumn('retailer_offers.price', '<=', 'wishlist_items.target_price'));
        }

        match ($f->oneOf('sort', array_keys(self::SORTS), 'price')) {
            'discount' => $q->orderByRaw('original_price IS NULL')->orderByRaw('(original_price - price) / original_price DESC'),
            'savings' => $q->orderByRaw('original_price IS NULL')->orderByRaw('(original_price - price) DESC'),
            'updated' => $q->orderByDesc('last_verified_at'),
            'discovered' => $q->orderByDesc('discovered_at'),
            'expiring' => $q->orderByRaw('expires_at IS NULL')->orderBy('expires_at'),
            'price_drop' => $q->orderByRaw('previous_price IS NULL')->orderByRaw('(price - previous_price) / previous_price ASC'),
            default => $q->orderBy('price'),
        };

        return $q->orderBy('retailer_offers.id');
    }
}
