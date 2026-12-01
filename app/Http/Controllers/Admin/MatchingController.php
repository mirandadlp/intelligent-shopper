<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RetailerProduct;
use App\Services\Monitoring\OfferRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Review retailer listings whose product match was uncertain or rejected. */
class MatchingController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status', 'needs_review');
        $listings = RetailerProduct::with(['product:id,name,gtin,image_url', 'retailer:id,name'])
            ->whereIn('match_status', $status === 'all' ? ['needs_review', 'rejected'] : [$status])
            ->latest('updated_at')
            ->paginate(25)->withQueryString()
            ->through(fn (RetailerProduct $l) => [
                'id' => $l->id, 'product_id' => $l->product_id, 'product' => $l->product?->name, 'product_gtin' => $l->product?->gtin,
                'retailer' => $l->retailer?->name, 'title' => $l->title, 'url' => $l->url, 'source_provider' => $l->source_provider,
                'match_status' => $l->match_status, 'match_confidence' => $l->match_confidence, 'match_notes' => $l->match_notes,
                'updated_at' => $l->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Matching', [
            'listings' => $listings,
            'filters' => ['status' => $status],
            'counts' => RetailerProduct::whereIn('match_status', ['needs_review', 'rejected'])
                ->selectRaw('match_status, COUNT(*) as total')->groupBy('match_status')->pluck('total', 'match_status'),
        ]);
    }

    public function update(Request $request, RetailerProduct $listing, OfferRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(['match_status' => ['required', Rule::in(['matched', 'rejected'])]]);
        $listing->update([
            'match_status' => $data['match_status'],
            'match_confidence' => $data['match_status'] === 'matched' ? 1.0 : 0.0,
            'match_notes' => trim(($listing->match_notes ? $listing->match_notes.' ' : '').'Reviewed by administrator.'),
        ]);
        if ($listing->product) {
            $recorder->refreshProductSummary($listing->product);
        }

        return back()->with('success', $data['match_status'] === 'matched' ? 'Listing approved for comparisons.' : 'Listing rejected.');
    }
}
