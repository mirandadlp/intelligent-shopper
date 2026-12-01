<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\Retailer;
use App\Models\RetailerOffer;
use App\Models\WishlistItem;
use App\Services\Deal\DealIndicatorService;
use App\Services\Recommendation\Recommendation;

/** Shapes models into the arrays consumed by the Vue pages. */
class Present
{
    public static function money($v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }

    public static function product(Product $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'brand' => $p->brand?->name,
            'brand_id' => $p->brand_id,
            'category' => $p->category?->name,
            'category_id' => $p->category_id,
            'image_url' => $p->image_url,
            'description' => $p->description,
            'model' => $p->model,
            'sku' => $p->sku,
            'gtin' => $p->gtin,
            'mpn' => $p->mpn,
            'availability' => $p->availability,
            'currency' => $p->reference_currency,
            'lowest_price' => self::money($p->lowest_price),
            'reference_price' => self::money($p->reference_price),
            'lowest_recorded_price' => self::money($p->lowest_recorded_price),
            'lowest_recorded_at' => $p->lowest_recorded_at?->toIso8601String(),
            'highest_recorded_price' => self::money($p->highest_recorded_price),
            'last_checked_at' => $p->last_checked_at?->toIso8601String(),
            'last_price_change_at' => $p->last_price_change_at?->toIso8601String(),
            'last_price_change_pct' => $p->last_price_change_pct !== null ? (float) $p->last_price_change_pct : null,
            'next_check_at' => $p->next_check_at?->toIso8601String(),
            'monitoring_status' => $p->monitoring_status,
            'is_demo' => $p->is_demo,
        ];
    }

    public static function item(WishlistItem $i): array
    {
        $p = $i->product;
        $trend = null;
        if ($p?->last_price_change_pct !== null && $p->last_price_change_at && $p->last_price_change_at->gt(now()->subDays(14))) {
            $trend = (float) $p->last_price_change_pct < 0 ? 'down' : 'up';
        }

        return [
            'id' => $i->id,
            'product' => $p ? self::product($p) : null,
            'wishlist_id' => $i->wishlist_id,
            'collection' => $i->wishlist?->name,
            'status' => $i->status,
            'currency' => $i->currency,
            'quantity' => $i->quantity,
            'preferred_size' => $i->preferred_size,
            'preferred_color' => $i->preferred_color,
            'preferred_condition' => $i->preferred_condition,
            'known_price' => self::money($i->known_price),
            'target_price' => self::money($i->target_price),
            'max_price' => self::money($i->max_price),
            'desired_purchase_date' => $i->desired_purchase_date?->toDateString(),
            'monitoring_frequency' => $i->monitoring_frequency,
            'notes' => $i->notes,
            'best_price' => self::money($i->best_price),
            'best_checkout_price' => self::money($i->best_checkout_price),
            'best_effective_price' => self::money($i->best_effective_price),
            'best_cashback_amount' => self::money($i->best_cashback_amount),
            'best_cashback_rate' => $i->best_cashback_rate !== null ? (float) $i->best_cashback_rate : null,
            'reference_price' => self::money($i->reference_price),
            'discount_pct' => $i->discount_pct !== null ? (float) $i->discount_pct : null,
            'savings_amount' => self::money($i->savings_amount),
            'target_gap_pct' => $i->target_gap_pct !== null ? (float) $i->target_gap_pct : null,
            'below_target' => $i->isBelowTarget(),
            'has_promo_code' => $i->has_promo_code,
            'has_free_shipping' => $i->has_free_shipping,
            'best_retailer' => $i->bestOffer?->retailer?->name,
            'best_retailer_id' => $i->bestOffer?->retailer_id,
            'best_offer_url' => $i->bestOffer?->retailerProduct?->url,
            'deal_indicator' => $i->deal_indicator,
            'deal_indicator_label' => $i->deal_indicator ? (DealIndicatorService::LABELS[$i->deal_indicator] ?? null) : null,
            'recommendation' => $i->recommendation,
            'recommendation_label' => $i->recommendation ? (Recommendation::LABELS[$i->recommendation] ?? null) : null,
            'recommendation_reason' => $i->recommendation_reason,
            'trend' => $trend,
            'evaluated_at' => $i->evaluated_at?->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
            'purchased_at' => $i->purchased_at?->toIso8601String(),
        ];
    }

    public static function offer(RetailerOffer $o): array
    {
        $discount = ($o->original_price && $o->original_price > $o->price)
            ? round(((float) $o->original_price - (float) $o->price) / (float) $o->original_price * 100, 1) : null;

        return [
            'id' => $o->id,
            'product_id' => $o->product_id,
            'product' => $o->relationLoaded('product') && $o->product ? ['id' => $o->product->id, 'name' => $o->product->name,
                'brand' => $o->product->brand?->name, 'image_url' => $o->product->image_url] : null,
            'retailer' => $o->retailer ? self::retailerBrief($o->retailer) : null,
            'url' => $o->retailerProduct?->url,
            'price' => self::money($o->price),
            'original_price' => self::money($o->original_price),
            'previous_price' => self::money($o->previous_price),
            'discount_pct' => $discount,
            'savings' => $discount ? self::money((float) $o->original_price - (float) $o->price) : null,
            'currency' => $o->currency,
            'shipping_cost' => self::money($o->shipping_cost),
            'availability' => $o->availability,
            'condition' => $o->condition,
            'variant_label' => $o->variant_label,
            'is_online' => $o->is_online,
            'is_in_store' => $o->is_in_store,
            'pickup_available' => $o->pickup_available,
            'tags' => $o->tags ?? [],
            'verification_status' => $o->verification_status,
            'expires_at' => $o->expires_at?->toIso8601String(),
            'discovered_at' => $o->discovered_at?->toIso8601String(),
            'last_verified_at' => $o->last_verified_at?->toIso8601String(),
            'last_price_change_at' => $o->last_price_change_at?->toIso8601String(),
            'source_provider' => $o->source_provider,
            'is_demo' => $o->is_demo,
        ];
    }

    public static function retailerBrief(Retailer $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'domain' => $r->domain, 'country_code' => $r->country_code,
            'is_authorized' => $r->is_authorized, 'is_demo' => $r->is_demo, 'is_marketplace' => $r->is_marketplace];
    }

    public static function code(PromotionalCode $c): array
    {
        return [
            'id' => $c->id,
            'retailer' => $c->retailer ? self::retailerBrief($c->retailer) : null,
            'code' => $c->code,
            'title' => $c->title,
            'description' => $c->describeDiscount(),
            'discount_type' => $c->discount_type,
            'discount_value' => (float) $c->discount_value,
            'currency' => $c->currency,
            'max_discount' => self::money($c->max_discount),
            'min_purchase' => self::money($c->min_purchase),
            'scope' => $c->scope,
            'restrictions' => $c->restrictions,
            'countries' => $c->countries,
            'stackable' => $c->stackable,
            'requires_membership' => $c->requires_membership,
            'first_time_customer_only' => $c->first_time_customer_only,
            'excludes_sale_items' => $c->excludes_sale_items,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'expires_at' => $c->expires_at?->toIso8601String(),
            'verification_status' => $c->verification_status,
            'report_count' => $c->report_count,
            'source_url' => $c->source_url,
            'last_checked_at' => $c->last_checked_at?->toIso8601String(),
            'is_demo' => $c->is_demo,
        ];
    }

    /** Category tree for selects. */
    public static function categoryTree(): array
    {
        return Category::whereNull('parent_id')->where('is_active', true)->with('children')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug,
                'children' => $c->children->where('is_active', true)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()])
            ->all();
    }
}
