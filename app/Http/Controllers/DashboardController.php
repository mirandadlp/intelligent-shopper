<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\PriceHistory;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;
use App\Models\SaleEvent;
use App\Models\WishlistItem;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $active = WishlistItem::with(['product.brand', 'bestOffer.retailer', 'bestOffer.retailerProduct', 'wishlist'])
            ->where('user_id', $user->id)->where('status', 'active')->get();
        $productIds = $active->pluck('product_id');
        $retailerIds = RetailerOffer::whereIn('product_id', $productIds)->pluck('retailer_id')->unique();

        $onSale = $active->filter(fn ($i) => (float) $i->discount_pct > 0);
        $atTarget = $active->filter(fn ($i) => $i->isBelowTarget());
        $drops = $active->filter(fn ($i) => $i->product->last_price_change_pct !== null && (float) $i->product->last_price_change_pct <= -(float) config('deals.indicators.significant_drop_pct')
            && $i->product->last_price_change_at?->gt(now()->subDays(7)))
            ->sortBy(fn ($i) => (float) $i->product->last_price_change_pct);

        // Restocks: observations in the last 7 days that went from out_of_stock to available
        $restocked = $active->filter(function ($i) {
            $recent = PriceHistory::where('product_id', $i->product_id)->where('observed_at', '>=', now()->subDays(7))
                ->orderBy('observed_at')->pluck('availability');

            return $recent->contains('out_of_stock') && in_array($recent->last(), ['in_stock', 'low_stock'], true);
        });

        // Spend breakdown by collection for the donut chart (best checkout price × quantity)
        $byCollection = $active->groupBy(fn ($i) => $i->wishlist?->name ?? 'Unsorted')
            ->map(fn ($g, $name) => ['name' => $name, 'value' => round($g->sum(fn ($i) => (float) $i->best_checkout_price), 2), 'count' => $g->count()])
            ->sortByDesc('value')->values();

        // 30-day trend of the wishlist total: for each day, each product contributes its most recent daily
        // lowest price (carried forward). Days before every product has an observation are omitted so the
        // total is never distorted by products entering the series.
        $daily = PriceHistory::whereIn('product_id', $productIds)->where('observed_at', '>=', now()->subDays(60))
            ->whereNotIn('availability', ['out_of_stock'])
            ->selectRaw('DATE(observed_at) as day, product_id, MIN(price) as price')->groupBy('day', 'product_id')->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->pluck('price', 'day')->map(fn ($p) => (float) $p)->sortKeys());
        $trend = collect();
        if ($daily->isNotEmpty()) {
            $last = [];
            for ($d = now()->subDays(60)->startOfDay(); $d->lte(now()); $d->addDay()) {
                $key = $d->toDateString();
                foreach ($daily as $pid => $series) {
                    if (isset($series[$key])) {
                        $last[$pid] = $series[$key];
                    }
                }
                if ($d->gte(now()->subDays(30)->startOfDay()) && count($last) === $daily->count()) {
                    $trend->push(['date' => $key, 'value' => round(array_sum($last), 2), 'products' => count($last)]);
                }
            }
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'monitored' => $active->count(),
                'potential_savings' => round($active->sum(fn ($i) => (float) $i->savings_amount), 2),
                'on_sale' => $onSale->count(),
                'at_target' => $atTarget->count(),
                'total_checkout' => round($active->sum(fn ($i) => (float) $i->best_checkout_price), 2),
                'cashback' => round($active->sum(fn ($i) => (float) $i->best_cashback_amount), 2),
                'currency' => $user->preferences()->currency,
            ],
            'atTarget' => $atTarget->take(6)->map(fn ($i) => Present::item($i))->values(),
            'priceDrops' => $drops->take(6)->map(fn ($i) => Present::item($i))->values(),
            'restocked' => $restocked->take(6)->map(fn ($i) => Present::item($i))->values(),
            'recentOffers' => RetailerOffer::with(['retailer', 'retailerProduct', 'product.brand'])->whereIn('product_id', $productIds)
                ->whereNotNull('discovered_at')->orderByDesc('discovered_at')->limit(6)->get()->map(fn ($o) => Present::offer($o)),
            'expiringCodes' => PromotionalCode::usable()->with('retailer')->whereIn('retailer_id', $retailerIds)
                ->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7))->orderBy('expires_at')->limit(6)->get()
                ->map(fn ($c) => Present::code($c)),
            'upcomingEvents' => SaleEvent::visibleTo($user)->with('retailer')->where('starts_on', '>=', now()->toDateString())
                ->orderBy('starts_on')->limit(6)->get()
                ->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'type' => $e->type, 'is_confirmed' => $e->is_confirmed,
                    'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on?->toDateString(), 'retailer' => $e->retailer?->name,
                    'discount_summary' => $e->discount_summary, 'is_demo' => $e->is_demo]),
            'byCollection' => $byCollection,
            'trend' => $trend,
            'recentNotifications' => AppNotification::where('user_id', $user->id)->latest()->limit(5)->get(['id', 'type', 'title', 'severity', 'created_at', 'read_at', 'action_url']),
        ]);
    }
}
