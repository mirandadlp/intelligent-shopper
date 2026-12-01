<?php

namespace App\Http\Controllers;

use App\Models\Wishlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Custom wishlist collections (Home, Beauty, Holiday Shopping, …). */
class WishlistController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('wishlists')->where('user_id', $request->user()->id)],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9\-]+$/'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $request->user()->wishlists()->create($data + ['sort_order' => $request->user()->wishlists()->count()]);

        return back()->with('success', 'Collection created.');
    }

    public function update(Request $request, Wishlist $wishlist): RedirectResponse
    {
        $this->authorize('update', $wishlist);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('wishlists')->where('user_id', $request->user()->id)->ignore($wishlist->id)],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9\-]+$/'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $wishlist->update($data);

        return back()->with('success', 'Collection updated.');
    }

    public function destroy(Wishlist $wishlist): RedirectResponse
    {
        $this->authorize('delete', $wishlist);
        $wishlist->delete(); // items are kept (wishlist_id set to null)

        return back()->with('success', 'Collection deleted. Its items were kept as unsorted.');
    }
}
