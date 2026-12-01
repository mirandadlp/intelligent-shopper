<?php

namespace App\Http\Controllers;

use App\Models\PriceAlert;
use App\Models\WishlistItem;
use App\Services\Monitoring\WishlistItemEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PriceAlertController extends Controller
{
    public function store(Request $request, WishlistItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $data = $request->validate([
            'type' => ['required', Rule::in(PriceAlert::TYPES)],
            'threshold_price' => ['nullable', 'required_if:type,target_price', 'numeric', 'min:0', 'max:9999999'],
            'threshold_pct' => ['nullable', 'required_if:type,percent_drop', 'numeric', 'min:1', 'max:90'],
        ]);
        PriceAlert::updateOrCreate(['wishlist_item_id' => $item->id, 'type' => $data['type']], [
            'user_id' => $item->user_id,
            'threshold_price' => $data['threshold_price'] ?? null,
            'threshold_pct' => $data['threshold_pct'] ?? null,
            'is_active' => true,
        ]);
        if ($data['type'] === 'target_price') {
            $item->forceFill(['target_price' => $data['threshold_price']])->save();
            app(WishlistItemEvaluator::class)->evaluate($item);
        }

        return back()->with('success', 'Price alert saved.');
    }

    public function update(Request $request, PriceAlert $alert): RedirectResponse
    {
        $this->authorize('update', $alert);
        $alert->update($request->validate(['is_active' => ['required', 'boolean']]));

        return back()->with('success', $alert->is_active ? 'Alert enabled.' : 'Alert disabled.');
    }

    public function destroy(PriceAlert $alert): RedirectResponse
    {
        $this->authorize('delete', $alert);
        $alert->delete();

        return back()->with('success', 'Alert removed.');
    }
}
