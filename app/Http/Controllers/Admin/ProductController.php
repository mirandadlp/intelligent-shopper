<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $products = Product::with(['brand:id,name', 'category:id,name'])
            ->withCount(['wishlistItems as watchers_count' => fn ($q) => $q->where('status', 'active'), 'retailerProducts as listings_count'])
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")
                ->orWhere('gtin', 'like', "%{$t}%")->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$t}%"))))
            ->when($request->input('status'), fn ($q, $s) => $q->where('monitoring_status', $s))
            ->when($request->boolean('demo'), fn ($q) => $q->where('is_demo', true))
            ->orderByDesc('created_at')
            ->paginate(25)->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id, 'name' => $p->name, 'brand' => $p->brand?->name, 'category_id' => $p->category_id,
                'category' => $p->category?->name, 'image_url' => $p->image_url, 'gtin' => $p->gtin,
                'monitoring_status' => $p->monitoring_status, 'monitoring_frequency' => $p->monitoring_frequency,
                'consecutive_failures' => $p->consecutive_failures,
                'next_check_at' => $p->next_check_at?->toIso8601String(), 'last_checked_at' => $p->last_checked_at?->toIso8601String(),
                'lowest_price' => $p->lowest_price !== null ? (float) $p->lowest_price : null, 'currency' => $p->reference_currency,
                'watchers_count' => $p->watchers_count, 'listings_count' => $p->listings_count, 'is_demo' => $p->is_demo,
            ]);

        return Inertia::render('Admin/Products', [
            'products' => $products,
            'filters' => $request->only(['q', 'status', 'demo']),
            'categories' => Category::orderBy('name')->get(['id', 'name', 'parent_id']),
            'frequencies' => array_keys(Product::FREQUENCIES),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'monitoring_frequency' => ['required', Rule::in(array_keys(Product::FREQUENCIES))],
        ]);
        $minutes = Product::frequencyMinutes($data['monitoring_frequency']);
        $product->fill($data);
        if ($product->isDirty('monitoring_frequency')) {
            $product->next_check_at = $minutes === null ? null : ($product->last_checked_at ?? now())->copy()->addMinutes($minutes);
        }
        $product->save();

        return back()->with('success', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->with('success', 'Product deleted (including its listings, offers, history and wishlist entries).');
    }
}
