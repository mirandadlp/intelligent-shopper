<?php

namespace App\Http\Controllers;

use App\Models\OfferReport;
use App\Models\RetailerOffer;
use App\Models\SavedFilter;
use App\Services\Filters\FilterInput;
use App\Services\Filters\OfferFilter;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OfferController extends Controller
{
    public function index(Request $request, OfferFilter $filter): Response
    {
        $user = $request->user();
        $input = FilterInput::from($request->except('page'));
        $offers = $filter->apply(RetailerOffer::query()->with(['retailer', 'retailerProduct', 'product.brand']), $input, $user)
            ->paginate(30)->withQueryString();

        return Inertia::render('Offers/Index', [
            'offers' => $offers->through(fn ($o) => Present::offer($o)),
            'filters' => $input->values,
            'sorts' => OfferFilter::SORTS,
            'filterOptions' => app(WishlistItemController::class)->filterOptions($user),
            'savedFilters' => SavedFilter::where('user_id', $user->id)->where('context', 'offers')->orderBy('name')->get(['id', 'name', 'filters']),
        ]);
    }

    public function report(Request $request, RetailerOffer $offer): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['invalid', 'expired', 'wrong_price', 'wrong_product', 'other'])],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless($request->user()->wishlistItems()->where('product_id', $offer->product_id)->exists(), 403);

        $report = OfferReport::firstOrCreate(
            ['user_id' => $request->user()->id, 'reportable_type' => RetailerOffer::class, 'reportable_id' => $offer->id],
            $data + ['status' => 'open']
        );
        if ($report->wasRecentlyCreated && $offer->verification_status === 'verified'
            && $offer->reports()->where('status', 'open')->count() >= 2) {
            $offer->update(['verification_status' => 'reported']);
        }

        return back()->with('success', 'Thanks — the offer has been reported for review.');
    }
}
