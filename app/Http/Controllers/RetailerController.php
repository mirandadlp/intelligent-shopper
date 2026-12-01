<?php

namespace App\Http\Controllers;

use App\Models\CashbackOffer;
use App\Models\DataProvider;
use App\Models\Retailer;
use App\Services\Deal\UserContext;
use App\Services\Monitoring\WishlistItemEvaluator;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RetailerController extends Controller
{
    public function index(Request $request, ProviderRegistry $registry): Response
    {
        $user = $request->user();
        $prefs = $user->retailerPreferences()->pluck('preference', 'retailers.id');
        $productIds = $user->wishlistItems()->pluck('product_id');

        $retailers = Retailer::where('is_active', true)
            ->withCount(['offers as wishlist_offers_count' => fn ($q) => $q->whereIn('product_id', $productIds)])
            ->withCount(['promotionalCodes as active_codes_count' => fn ($q) => $q->usable()])
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('domain', 'like', "%{$t}%")))
            ->orderByDesc('wishlist_offers_count')->orderBy('name')->get()
            ->map(fn (Retailer $r) => [
                'id' => $r->id, 'name' => $r->name, 'domain' => $r->domain, 'country_code' => $r->country_code, 'currency' => $r->currency,
                'is_authorized' => $r->is_authorized, 'is_marketplace' => $r->is_marketplace, 'has_online' => $r->has_online,
                'has_in_store' => $r->has_in_store, 'offers_pickup' => $r->offers_pickup, 'ships_internationally' => $r->ships_internationally,
                'free_shipping_threshold' => $r->free_shipping_threshold !== null ? (float) $r->free_shipping_threshold : null,
                'loyalty_program' => $r->loyalty_program, 'is_demo' => $r->is_demo,
                'wishlist_offers_count' => $r->wishlist_offers_count, 'active_codes_count' => $r->active_codes_count,
                'best_cashback' => CashbackOffer::usable()->where('retailer_id', $r->id)->max('rate'),
                'preference' => $prefs[$r->id] ?? null,
            ]);

        $registry->sync();

        return Inertia::render('Retailers/Index', [
            'retailers' => $retailers,
            'providers' => DataProvider::orderBy('priority')->get(['key', 'name', 'capabilities', 'is_enabled', 'status', 'status_message', 'last_success_at']),
            'filters' => $request->only('q'),
        ]);
    }

    public function preference(Request $request, Retailer $retailer): RedirectResponse
    {
        $data = $request->validate(['preference' => ['nullable', Rule::in(['preferred', 'excluded'])]]);
        $user = $request->user();
        if (empty($data['preference'])) {
            $user->retailerPreferences()->detach($retailer->id);
        } else {
            $user->retailerPreferences()->syncWithoutDetaching([$retailer->id => ['preference' => $data['preference']]]);
        }

        // Re-evaluate the user's items so exclusions/preferences apply immediately
        $evaluator = app(WishlistItemEvaluator::class);
        $context = UserContext::forUser($user);
        $user->wishlistItems()->where('status', 'active')
            ->whereHas('product.offers', fn ($q) => $q->where('retailer_id', $retailer->id))
            ->get()->each(fn ($item) => $evaluator->evaluate($item, $context));

        return back()->with('success', match ($data['preference'] ?? null) {
            'preferred' => "{$retailer->name} marked as preferred.",
            'excluded' => "{$retailer->name} excluded from comparisons.",
            default => "{$retailer->name} preference cleared.",
        });
    }
}
