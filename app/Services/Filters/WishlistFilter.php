<?php

namespace App\Services\Filters;

use App\Models\Category;
use App\Models\RetailerOffer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies the advanced filter set to a user's wishlist items. Item-level values (effective price,
 * discount, savings, cashback) come from the cached evaluation; offer-level criteria (channel,
 * retailer, shipping, tags) are matched against the product's current retailer offers.
 */
class WishlistFilter
{
    public const SORTS = [
        'effective_price' => 'Lowest effective price',
        'discount' => 'Highest percentage discount',
        'savings' => 'Highest dollar savings',
        'updated' => 'Most recently updated',
        'added' => 'Recently added',
        'cashback' => 'Highest cashback',
        'expiring' => 'Soonest expiring',
        'price_drop' => 'Largest recent price drop',
        'target' => 'Closest to target price',
    ];

    public function apply(Builder $query, FilterInput $f, User $user): Builder
    {
        $q = $query->where('wishlist_items.user_id', $user->id);
        $prefs = $user->preferences();

        // Status / collection / text
        $q->when($f->oneOf('status', ['active', 'paused', 'purchased']), fn ($q, $s) => $q->where('wishlist_items.status', $s));
        $q->when($f->int('wishlist_id'), fn ($q, $id) => $q->where('wishlist_items.wishlist_id', $id));
        $q->when($f->str('q'), fn ($q, $term) => $q->whereHas('product', fn ($p) => $p->where('name', 'like', '%'.$term.'%')
            ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', '%'.$term.'%'))
            ->orWhere('model', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%')));

        // ---- Pricing
        $priceColumn = match ($f->oneOf('price_basis', ['price', 'checkout', 'effective'], 'checkout')) {
            'price' => 'best_price',
            'effective' => 'best_effective_price',
            default => 'best_checkout_price',
        };
        $q->when($f->num('price_min'), fn ($q, $v) => $q->where($priceColumn, '>=', $v));
        $q->when($f->num('price_max'), fn ($q, $v) => $q->where($priceColumn, '<=', $v));
        $q->when($f->num('effective_max'), fn ($q, $v) => $q->where('best_effective_price', '<=', $v));
        $q->when($f->num('target_max'), fn ($q, $v) => $q->where('target_price', '<=', $v));
        $q->when($f->num('discount_min'), fn ($q, $v) => $q->where('discount_pct', '>=', $v));
        $q->when($f->num('savings_min'), fn ($q, $v) => $q->where('savings_amount', '>=', $v));
        $q->when($f->num('cashback_min'), fn ($q, $v) => $q->where('best_cashback_rate', '>=', $v));
        $q->when($f->bool('free_shipping'), fn ($q) => $q->where('has_free_shipping', true));
        $q->when($f->bool('below_target'), fn ($q) => $q->whereNotNull('target_price')->whereColumn('best_checkout_price', '<=', 'target_price'));
        $q->when($f->bool('at_lowest_recorded'), fn ($q) => $q->whereHas('product', fn ($p) => $p->whereNotNull('lowest_recorded_price')
            ->whereColumn('products.lowest_price', '<=', 'products.lowest_recorded_price')));
        $q->when($f->num('lowest_recorded_max'), fn ($q, $v) => $q->whereHas('product', fn ($p) => $p->where('lowest_recorded_price', '<=', $v)));
        $q->when($f->str('deal_indicator'), fn ($q, $v) => $q->where('deal_indicator', $v));
        $q->when($f->str('recommendation'), fn ($q, $v) => $q->where('recommendation', $v));

        // ---- Dates
        $this->dateRange($q, 'wishlist_items.created_at', $f, 'added');
        $this->dateRange($q, 'wishlist_items.desired_purchase_date', $f, 'desired');
        if ($f->date('checked_from') || $f->date('checked_to')) {
            $q->whereHas('product', fn ($p) => $this->dateRange($p, 'last_checked_at', $f, 'checked'));
        }
        if ($f->date('changed_from') || $f->date('changed_to')) {
            $q->whereHas('product', fn ($p) => $this->dateRange($p, 'last_price_change_at', $f, 'changed'));
        }
        if ($f->date('discovered_from') || $f->date('discovered_to')) {
            $q->whereHas('product.offers', fn ($o) => $this->dateRange($o, 'discovered_at', $f, 'discovered'));
        }
        if ($expiring = $f->oneOf('expiring', ['today', 'week'])) {
            $until = $expiring === 'today' ? now()->endOfDay() : now()->addWeek()->endOfDay();
            $q->where(fn ($q) => $q->whereHas('product.offers', fn ($o) => $o->whereBetween('expires_at', [now(), $until]))
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('promotional_codes')
                    ->join('retailer_offers', 'retailer_offers.retailer_id', '=', 'promotional_codes.retailer_id')
                    ->whereColumn('retailer_offers.product_id', 'wishlist_items.product_id')
                    ->whereBetween('promotional_codes.expires_at', [now(), $until])));
        }
        if ($f->bool('upcoming_sales')) {
            $q->whereHas('product', fn ($p) => $p->whereExists(fn ($sub) => $sub->selectRaw('1')->from('sale_events')
                ->whereNull('sale_events.user_id')->where('starts_on', '>=', now()->toDateString())
                ->where('starts_on', '<=', now()->addDays(30)->toDateString())
                ->where(fn ($w) => $w->whereColumn('sale_events.category_id', 'products.category_id')
                    ->orWhereIn('sale_events.retailer_id', fn ($r) => $r->select('retailer_id')->from('retailer_offers')->whereColumn('retailer_offers.product_id', 'products.id')))));
        }

        // ---- Product
        if ($categoryId = $f->int('category_id')) {
            $ids = Category::find($categoryId)?->selfAndDescendantIds() ?? [$categoryId];
            $q->whereHas('product', fn ($p) => $p->whereIn('category_id', $ids));
        }
        $q->when($f->int('subcategory_id'), fn ($q, $id) => $q->whereHas('product', fn ($p) => $p->where('category_id', $id)));
        $q->when($f->ids('brand_ids'), fn ($q, $ids) => $q->whereHas('product', fn ($p) => $p->whereIn('brand_id', $ids)));
        $q->when($f->str('size'), fn ($q, $v) => $q->where('preferred_size', 'like', '%'.$v.'%'));
        $q->when($f->str('color'), fn ($q, $v) => $q->where('preferred_color', 'like', '%'.$v.'%'));
        $q->when($f->str('model'), fn ($q, $v) => $q->whereHas('product', fn ($p) => $p->where('model', 'like', '%'.$v.'%')->orWhere('mpn', 'like', '%'.$v.'%')));
        $q->when($f->list('availability'), fn ($q, $v) => $q->whereHas('product', fn ($p) => $p->whereIn('availability', $v)));
        $q->when($f->bool('new_products'), fn ($q) => $q->whereHas('product', fn ($p) => $p->where('products.created_at', '>=', now()->subDays(14))));

        // ---- Offer-level criteria (any current offer for the product must satisfy all of them)
        $offerFilters = $this->offerConstraints($f, $user, $prefs);
        if ($offerFilters) {
            $q->whereHas('product.offers', function ($o) use ($offerFilters) {
                foreach ($offerFilters as $constraint) {
                    $constraint($o);
                }
            });
        }

        // Promotional code / cashback availability (current, for the item's retailers)
        $q->when($f->bool('has_promo'), fn ($q) => $q->where('has_promo_code', true));
        $q->when($f->bool('has_cashback'), fn ($q) => $q->where('best_cashback_amount', '>', 0));

        return $this->sort($q, $f->oneOf('sort', array_keys(self::SORTS), 'added'));
    }

    /** @return array<int, \Closure> */
    public function offerConstraints(FilterInput $f, User $user, $prefs): array
    {
        $c = [];
        $userCountry = strtoupper($prefs->country_code ?: 'US');

        if ($cond = $f->list('condition')) {
            $c[] = fn ($o) => $o->whereIn('retailer_offers.condition', $cond);
        }
        if ($ids = $f->ids('retailer_ids')) {
            $c[] = fn ($o) => $o->whereIn('retailer_offers.retailer_id', $ids);
        }
        if ($f->bool('authorized_only')) {
            $c[] = fn ($o) => $o->whereHas('retailer', fn ($r) => $r->where('is_authorized', true));
        }
        if ($f->bool('preferred_only')) {
            $preferred = $user->preferredRetailerIds();
            $c[] = fn ($o) => $o->whereIn('retailer_offers.retailer_id', $preferred ?: [0]);
        }
        // Retailers the user has excluded are never used to satisfy a filter
        if ($excluded = $user->excludedRetailerIds()) {
            $c[] = fn ($o) => $o->whereNotIn('retailer_offers.retailer_id', $excluded);
        }
        if ($tags = array_intersect($f->list('offer_tags'), RetailerOffer::TAGS)) {
            $c[] = function ($o) use ($tags) {
                $o->where(function ($w) use ($tags) {
                    foreach ($tags as $tag) {
                        $w->orWhereJsonContains('retailer_offers.tags', $tag);
                    }
                });
            };
        }
        if ($f->bool('in_stock_only')) {
            $c[] = fn ($o) => $o->whereIn('retailer_offers.availability', ['in_stock', 'low_stock']);
        }

        // Shopping channel
        match ($f->oneOf('channel', ['online', 'in_store', 'both', 'pickup', 'same_day', 'standard', 'international'])) {
            'online' => $c[] = fn ($o) => $o->where('is_online', true)->where('is_in_store', false),
            'in_store' => $c[] = fn ($o) => $o->where('is_in_store', true)->where('is_online', false),
            'both' => $c[] = fn ($o) => $o->where('is_online', true)->where('is_in_store', true),
            'pickup' => $c[] = fn ($o) => $o->where('pickup_available', true),
            'same_day' => $c[] = fn ($o) => $o->where('same_day_delivery', true),
            'standard' => $c[] = fn ($o) => $o->where('is_online', true),
            'international' => $c[] = fn ($o) => $o->where('ships_internationally', true),
            default => null,
        };

        // Geography
        if ($scope = $f->oneOf('retailer_scope', ['domestic', 'international'])) {
            $c[] = fn ($o) => $o->whereHas('retailer', fn ($r) => $scope === 'domestic'
                ? $r->where('country_code', $userCountry) : $r->where('country_code', '!=', $userCountry));
        }
        if ($country = $f->str('country', 2)) {
            $c[] = fn ($o) => $o->whereHas('retailer', fn ($r) => $r->where('country_code', strtoupper($country)));
        }
        if ($f->bool('ships_to_me')) {
            $c[] = fn ($o) => $o->whereHas('retailer', fn ($r) => $r->where('country_code', $userCountry)
                ->orWhereJsonContains('ships_to', $userCountry)
                ->orWhere(fn ($w) => $w->where('ships_internationally', true)->whereNull('ships_to')));
        }
        if ($currency = $f->str('currency', 3)) {
            $c[] = fn ($o) => $o->where('retailer_offers.currency', strtoupper($currency));
        }
        $region = $f->str('region');
        $city = $f->str('city');
        $postal = $f->str('postal_code', 20);
        $distance = $f->num('distance_km');
        if ($region || $city || $postal || ($distance && $prefs->latitude !== null)) {
            $c[] = function ($o) use ($region, $city, $postal, $distance, $prefs) {
                $o->whereHas('retailer.locations', function ($l) use ($region, $city, $postal, $distance, $prefs) {
                    $l->when($region, fn ($l) => $l->where('region', $region))
                        ->when($city, fn ($l) => $l->where('city', 'like', $city.'%'))
                        ->when($postal, fn ($l) => $l->where('postal_code', 'like', $postal.'%'));
                    if ($distance && $prefs->latitude !== null && $prefs->longitude !== null) {
                        $l->whereNotNull('latitude')->whereRaw(
                            '(6371 * ACOS(LEAST(1, COS(RADIANS(?)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(latitude))))) <= ?',
                            [$prefs->latitude, $prefs->longitude, $prefs->latitude, $distance]
                        );
                    }
                });
            };
        }

        return $c;
    }

    protected function dateRange(Builder $q, string $column, FilterInput $f, string $prefix): Builder
    {
        if ($from = $f->date($prefix.'_from')) {
            $q->where($column, '>=', $from->startOfDay());
        }
        if ($to = $f->date($prefix.'_to')) {
            $q->where($column, '<=', $to->endOfDay());
        }

        return $q;
    }

    public function sort(Builder $q, string $sort): Builder
    {
        $nullsLast = fn (string $col, string $dir = 'asc') => $q->orderByRaw("{$col} IS NULL")->orderBy($col, $dir);

        match ($sort) {
            'effective_price' => $nullsLast('wishlist_items.best_effective_price'),
            'discount' => $nullsLast('wishlist_items.discount_pct', 'desc'),
            'savings' => $nullsLast('wishlist_items.savings_amount', 'desc'),
            'updated' => $q->orderByDesc('wishlist_items.evaluated_at'),
            'cashback' => $nullsLast('wishlist_items.best_cashback_amount', 'desc'),
            'expiring' => $q->orderByRaw('(SELECT MIN(ro.expires_at) FROM retailer_offers ro WHERE ro.product_id = wishlist_items.product_id AND ro.expires_at > ?) IS NULL', [now()])
                ->orderByRaw('(SELECT MIN(ro.expires_at) FROM retailer_offers ro WHERE ro.product_id = wishlist_items.product_id AND ro.expires_at > ?)', [now()]),
            'price_drop' => $q->orderByRaw('(SELECT p.last_price_change_pct FROM products p WHERE p.id = wishlist_items.product_id) IS NULL')
                ->orderByRaw('(SELECT p.last_price_change_pct FROM products p WHERE p.id = wishlist_items.product_id) ASC'),
            'target' => $nullsLast('wishlist_items.target_gap_pct'),
            default => $q->orderByDesc('wishlist_items.created_at'),
        };

        return $q->orderByDesc('wishlist_items.id');
    }
}
