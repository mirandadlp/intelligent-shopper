<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PromotionalCode;
use App\Models\Retailer;
use App\Models\RetailerOffer;
use App\Models\WishlistItem;
use App\Services\Monitoring\WishlistItemEvaluator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PromotionalCodeController extends Controller
{
    public const STATUSES = ['verified', 'reported', 'unverified', 'expired', 'unavailable'];

    public function index(Request $request): Response
    {
        $codes = PromotionalCode::with('retailer:id,name')
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%{$t}%")
                ->orWhere('title', 'like', "%{$t}%")->orWhereHas('retailer', fn ($r) => $r->where('name', 'like', "%{$t}%"))))
            ->when($request->input('status'), fn ($q, $s) => $q->where('verification_status', $s))
            ->orderByRaw('expires_at IS NULL')->orderBy('expires_at')
            ->paginate(25)->withQueryString()
            ->through(fn (PromotionalCode $c) => $this->present($c));

        return Inertia::render('Admin/PromoCodes', [
            'codes' => $codes,
            'filters' => $request->only(['q', 'status']),
            'retailers' => Retailer::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'statuses' => self::STATUSES,
        ]);
    }

    protected function present(PromotionalCode $c): array
    {
        return [
            'id' => $c->id, 'retailer_id' => $c->retailer_id, 'retailer' => $c->retailer?->name, 'code' => $c->code, 'title' => $c->title,
            'description' => $c->describeDiscount(), 'discount_type' => $c->discount_type, 'discount_value' => (float) $c->discount_value,
            'currency' => $c->currency, 'max_discount' => $c->max_discount !== null ? (float) $c->max_discount : null,
            'min_purchase' => $c->min_purchase !== null ? (float) $c->min_purchase : null, 'scope' => $c->scope,
            'eligible_category_ids' => $c->eligible_category_ids ?? [], 'eligible_brand_ids' => $c->eligible_brand_ids ?? [],
            'eligible_product_ids' => implode(', ', $c->eligible_product_ids ?? []),
            'excluded_category_ids' => $c->excluded_category_ids ?? [], 'excluded_brand_ids' => $c->excluded_brand_ids ?? [],
            'excluded_product_ids' => implode(', ', $c->excluded_product_ids ?? []),
            'restrictions' => $c->restrictions, 'countries' => implode(', ', $c->countries ?? []),
            'stackable' => $c->stackable, 'requires_membership' => $c->requires_membership,
            'first_time_customer_only' => $c->first_time_customer_only, 'excludes_sale_items' => $c->excludes_sale_items,
            'starts_at' => $c->starts_at?->format('Y-m-d\TH:i'), 'expires_at' => $c->expires_at?->format('Y-m-d\TH:i'),
            'verification_status' => $c->verification_status, 'report_count' => $c->report_count, 'source' => $c->source,
            'source_url' => $c->source_url, 'last_checked_at' => $c->last_checked_at?->toIso8601String(), 'is_demo' => $c->is_demo,
        ];
    }

    protected function validated(Request $request, ?PromotionalCode $code = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'retailer_id' => ['required', 'integer', 'exists:retailers,id'],
            'code' => ['required', 'string', 'max:80', 'regex:/^[A-Z0-9_\-]+$/',
                Rule::unique('promotional_codes')->where('retailer_id', $request->input('retailer_id'))->ignore($code?->id)],
            'title' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::in(['percent', 'fixed', 'free_shipping'])],
            'discount_value' => ['required_unless:discount_type,free_shipping', 'nullable', 'numeric', 'min:0', 'max:9999999',
                Rule::when($request->input('discount_type') === 'percent', ['max:100'])],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'max_discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'min_purchase' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'scope' => ['required', Rule::in(['sitewide', 'category', 'brand', 'product'])],
            'eligible_category_ids' => ['nullable', 'array'], 'eligible_category_ids.*' => ['integer', 'exists:categories,id'],
            'eligible_brand_ids' => ['nullable', 'array'], 'eligible_brand_ids.*' => ['integer', 'exists:brands,id'],
            'excluded_category_ids' => ['nullable', 'array'], 'excluded_category_ids.*' => ['integer', 'exists:categories,id'],
            'excluded_brand_ids' => ['nullable', 'array'], 'excluded_brand_ids.*' => ['integer', 'exists:brands,id'],
            'eligible_product_ids' => ['nullable', 'string', 'max:2000', 'regex:/^\d+(\s*,\s*\d+)*$/'],
            'excluded_product_ids' => ['nullable', 'string', 'max:2000', 'regex:/^\d+(\s*,\s*\d+)*$/'],
            'restrictions' => ['nullable', 'string', 'max:2000'],
            'countries' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*$/'],
            'stackable' => ['boolean'], 'requires_membership' => ['boolean'], 'first_time_customer_only' => ['boolean'], 'excludes_sale_items' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'verification_status' => ['required', Rule::in(self::STATUSES)],
            'source_url' => ['nullable', 'url:http,https', 'max:1000'],
        ]);

        $ids = fn ($s) => ! empty($s) ? array_values(array_unique(array_map('intval', explode(',', $s)))) : null;
        $data['eligible_product_ids'] = $ids($data['eligible_product_ids'] ?? null);
        $data['excluded_product_ids'] = $ids($data['excluded_product_ids'] ?? null);
        $data['countries'] = ! empty($data['countries']) ? array_map(fn ($c) => strtoupper(trim($c)), explode(',', $data['countries'])) : null;
        $data['currency'] = strtoupper($data['currency']);
        $data['discount_value'] = $data['discount_value'] ?? 0;
        foreach (['eligible_category_ids', 'eligible_brand_ids', 'excluded_category_ids', 'excluded_brand_ids'] as $k) {
            $data[$k] = ! empty($data[$k]) ? array_map('intval', $data[$k]) : null;
        }

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        PromotionalCode::create($this->validated($request) + ['source' => 'admin', 'last_checked_at' => now()]);
        $this->reevaluate((int) $request->input('retailer_id'));

        return back()->with('success', 'Promotional code created.');
    }

    public function update(Request $request, PromotionalCode $code): RedirectResponse
    {
        $code->update($this->validated($request, $code) + ['last_checked_at' => now()]);
        $this->reevaluate($code->retailer_id);

        return back()->with('success', 'Promotional code updated.');
    }

    public function destroy(PromotionalCode $code): RedirectResponse
    {
        $retailerId = $code->retailer_id;
        $code->delete();
        $this->reevaluate($retailerId);

        return back()->with('success', 'Promotional code deleted.');
    }

    /** Refresh cached wishlist evaluations that may be affected by a code change. */
    protected function reevaluate(int $retailerId): void
    {
        $productIds = RetailerOffer::where('retailer_id', $retailerId)->pluck('product_id');
        $evaluator = app(WishlistItemEvaluator::class);
        WishlistItem::with('user')->whereIn('product_id', $productIds)->where('status', 'active')->limit(500)->get()
            ->each(fn ($item) => rescue(fn () => $evaluator->evaluate($item), report: false));
    }
}
