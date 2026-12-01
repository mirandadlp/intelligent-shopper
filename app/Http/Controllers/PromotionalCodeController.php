<?php

namespace App\Http\Controllers;

use App\Models\OfferReport;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;
use App\Models\WishlistItem;
use App\Services\Deal\PromoEligibility;
use App\Services\Deal\UserContext;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PromotionalCodeController extends Controller
{
    public function index(Request $request, PromoEligibility $eligibility): Response
    {
        $user = $request->user();
        $context = UserContext::forUser($user);
        $scope = $request->input('scope', 'wishlist');

        $items = WishlistItem::with(['product.brand', 'product.category.parent'])->where('user_id', $user->id)->where('status', 'active')->get();
        $offers = RetailerOffer::with('retailer')->whereIn('product_id', $items->pluck('product_id'))->get()->groupBy('retailer_id');

        $codes = PromotionalCode::with('retailer')
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%{$t}%")
                ->orWhere('title', 'like', "%{$t}%")->orWhereHas('retailer', fn ($r) => $r->where('name', 'like', "%{$t}%"))))
            ->when($scope === 'wishlist', fn ($q) => $q->whereIn('retailer_id', $offers->keys()))
            ->when(! $request->boolean('include_expired'), fn ($q) => $q->usable())
            ->when($request->input('expiring') === 'week', fn ($q) => $q->whereBetween('expires_at', [now(), now()->addWeek()]))
            ->orderByRaw('expires_at IS NULL')->orderBy('expires_at')
            ->paginate(30)->withQueryString();

        // Associate each code with the wishlist items it applies to
        $codes->through(function (PromotionalCode $code) use ($items, $offers, $eligibility, $context) {
            $applies = [];
            foreach ($offers->get($code->retailer_id, collect()) as $offer) {
                $item = $items->firstWhere('product_id', $offer->product_id);
                if (! $item) {
                    continue;
                }
                $subtotal = (float) $offer->price * $item->quantity;
                $result = $eligibility->evaluate($code, $offer, $item->product, $subtotal, $offer->shipping_cost !== null ? (float) $offer->shipping_cost : null, $context);
                $applies[] = ['item_id' => $item->id, 'product' => $item->product->name, 'eligible' => $result->eligible,
                    'amount' => $result->amount, 'reasons' => $result->reasons];
            }

            return Present::code($code) + ['applies_to' => $applies];
        });

        return Inertia::render('Promotions/Index', [
            'codes' => $codes,
            'filters' => $request->only(['q', 'scope', 'include_expired', 'expiring']) + ['scope' => $scope],
        ]);
    }

    public function report(Request $request, PromotionalCode $code): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['invalid', 'expired', 'other'])],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $report = OfferReport::firstOrCreate(
            ['user_id' => $request->user()->id, 'reportable_type' => PromotionalCode::class, 'reportable_id' => $code->id],
            $data + ['status' => 'open']
        );
        if ($report->wasRecentlyCreated) {
            $code->increment('report_count');
            // Several independent reports demote a code to "reported" until an administrator reviews it
            if ($code->report_count >= 2 && in_array($code->verification_status, ['verified', 'unverified'], true)) {
                $code->update(['verification_status' => 'reported']);
            }
        }

        return back()->with('success', $report->wasRecentlyCreated ? 'Thanks — the code has been reported.' : 'You have already reported this code.');
    }
}
