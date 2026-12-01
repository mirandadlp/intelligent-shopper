<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\WishlistItem;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\ProviderRegistry;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Universal search: matches in the user's wishlist + live product discovery via configured providers. */
class DiscoverController extends Controller
{
    public function __invoke(Request $request, ProviderRegistry $registry): Response
    {
        $q = mb_substr(trim($request->string('q')->toString()), 0, 160);
        $user = $request->user();

        $wishlistMatches = $q === '' ? collect() : WishlistItem::with(['product.brand', 'bestOffer.retailer', 'bestOffer.retailerProduct', 'wishlist'])
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$q}%")))
            ->limit(8)->get()->map(fn ($i) => Present::item($i));

        // Products other users already monitor (shared catalog) — only public catalog data, never other users' wishlists
        $catalog = $q === '' ? collect() : Product::with('brand', 'category', 'lowestOfferRetailer')
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$q}%")))
            ->whereNotIn('id', $user->wishlistItems()->pluck('product_id'))
            ->whereNotNull('lowest_price')->limit(8)->get()
            ->map(fn ($p) => Present::product($p) + ['retailer' => $p->lowestOfferRetailer?->name]);

        $providers = collect($registry->implementing(ProductDiscoveryProvider::class))
            ->map(fn ($p) => ['key' => $p->key(), 'name' => $p->name(), 'is_demo' => $p->isDemo()])->values();

        return Inertia::render('Discover/Index', [
            'query' => $q,
            'wishlistMatches' => $wishlistMatches,
            'catalogMatches' => $catalog,
            'providers' => $providers,
        ]);
    }
}
