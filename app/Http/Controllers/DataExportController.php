<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GDPR-style export of everything the application stores about the user. */
class DataExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user()->load(['preference', 'wishlists', 'savedFilters', 'purchases', 'priceAlerts']);
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['id', 'name', 'email', 'email_verified_at', 'created_at']),
            'preferences' => $user->preference,
            'retailer_preferences' => $user->retailerPreferences()->get()->map(fn ($r) => ['retailer' => $r->name, 'preference' => $r->pivot->preference]),
            'collections' => $user->wishlists,
            'wishlist_items' => $user->wishlistItems()->with('product:id,name,brand_id,gtin,model', 'product.brand:id,name')->get()
                ->map(fn ($i) => array_merge($i->toArray(), ['product' => ['name' => $i->product->name, 'brand' => $i->product->brand?->name]])),
            'price_alerts' => $user->priceAlerts,
            'saved_filters' => $user->savedFilters,
            'purchases' => $user->purchases,
            'notifications' => $user->appNotifications()->latest()->limit(1000)->get(),
        ];

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, 'intelligent-wishlist-export-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json']);
    }
}
