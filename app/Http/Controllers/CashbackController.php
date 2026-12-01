<?php

namespace App\Http\Controllers;

use App\Models\CashbackOffer;
use App\Models\CashbackProvider;
use App\Models\RetailerOffer;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashbackController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $items = $user->wishlistItems()->with('product')->where('status', 'active')->get();
        $offersByRetailer = RetailerOffer::whereIn('product_id', $items->pluck('product_id'))->get()->groupBy('retailer_id');
        $scope = $request->input('scope', 'wishlist');

        $cashback = CashbackOffer::with(['provider', 'retailer'])
            ->when($scope === 'wishlist', fn ($q) => $q->whereIn('retailer_id', $offersByRetailer->keys()))
            ->when(! $request->boolean('include_expired'), fn ($q) => $q->usable())
            ->when($request->integer('provider_id'), fn ($q, $id) => $q->where('cashback_provider_id', $id))
            ->orderByDesc('rate')->get()
            ->map(function (CashbackOffer $c) use ($offersByRetailer, $items) {
                // Estimated cashback for the cheapest matching wishlist offer at this retailer
                $offer = $offersByRetailer->get($c->retailer_id)?->sortBy('price')->first();
                $estimate = null;
                if ($offer) {
                    $qty = $items->firstWhere('product_id', $offer->product_id)?->quantity ?? 1;
                    $base = (float) $offer->price * $qty;
                    $estimate = $c->rate_type === 'percent' ? $base * (float) $c->rate / 100 : (float) $c->rate;
                    if ($c->max_cashback !== null) {
                        $estimate = min($estimate, (float) $c->max_cashback);
                    }
                }

                return [
                    'id' => $c->id,
                    'provider' => ['id' => $c->provider->id, 'name' => $c->provider->name, 'type' => $c->provider->type, 'integration_status' => $c->provider->integration_status],
                    'retailer' => Present::retailerBrief($c->retailer),
                    'rate' => $c->describeRate(),
                    'rate_value' => (float) $c->rate,
                    'rate_type' => $c->rate_type,
                    'previous_rate' => $c->previous_rate !== null ? (float) $c->previous_rate : null,
                    'max_cashback' => Present::money($c->max_cashback),
                    'requirements' => $c->requirements,
                    'exclusions' => $c->exclusions,
                    'expires_at' => $c->expires_at?->toIso8601String(),
                    'verification_status' => $c->verification_status,
                    'source_url' => $c->source_url,
                    'last_verified_at' => $c->last_verified_at?->toIso8601String(),
                    'estimated_amount' => $estimate !== null ? round($estimate, 2) : null,
                    'estimate_product' => $offer ? $items->firstWhere('product_id', $offer->product_id)?->product?->name : null,
                    'is_demo' => $c->is_demo,
                ];
            });

        return Inertia::render('Cashback/Index', [
            'offers' => $cashback,
            'providers' => CashbackProvider::orderBy('name')->get(['id', 'name', 'type', 'website', 'integration_status', 'payout_terms']),
            'filters' => $request->only(['scope', 'include_expired', 'provider_id']) + ['scope' => $scope],
        ]);
    }
}
