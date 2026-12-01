<?php

namespace App\Http\Controllers;

use App\Models\SavedFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavedFilterController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'context' => ['required', Rule::in(['wishlist', 'offers', 'discover', 'promotions'])],
            'name' => ['required', 'string', 'max:120'],
            'filters' => ['required', 'array', 'max:60'],
            'filters.*' => ['nullable'],
        ]);
        // Only scalar values / flat lists are stored
        $filters = collect($data['filters'])->filter(fn ($v) => is_scalar($v) || (is_array($v) && collect($v)->every(fn ($x) => is_scalar($x))))
            ->except(['page'])->all();
        abort_if($request->user()->savedFilters()->count() >= 50, 422, 'You can save up to 50 presets.');

        SavedFilter::updateOrCreate(
            ['user_id' => $request->user()->id, 'context' => $data['context'], 'name' => $data['name']],
            ['filters' => $filters]
        );

        return back()->with('success', 'Filter preset saved.');
    }

    public function destroy(SavedFilter $savedFilter): RedirectResponse
    {
        $this->authorize('delete', $savedFilter);
        $savedFilter->delete();

        return back()->with('success', 'Filter preset deleted.');
    }
}
