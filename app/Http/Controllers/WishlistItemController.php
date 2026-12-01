<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWishlistItemRequest;
use App\Http\Requests\WishlistItemRequest;
use App\Models\Brand;
use App\Models\CashbackOffer;
use App\Models\MonitoringJob;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\Purchase;
use App\Models\Retailer;
use App\Models\RetailerOffer;
use App\Models\SavedFilter;
use App\Models\WishlistItem;
use App\Services\Catalog\ProductImporter;
use App\Services\Deal\DealCalculator;
use App\Services\Deal\DealIndicatorService;
use App\Services\Deal\OfferEvaluation;
use App\Services\Deal\PriceStatistics;
use App\Services\Deal\UserContext;
use App\Services\Filters\FilterInput;
use App\Services\Filters\WishlistFilter;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Monitoring\MonitoringScheduler;
use App\Services\Monitoring\ProductMonitor;
use App\Services\Monitoring\WishlistItemEvaluator;
use App\Services\Providers\Contracts\ProductUrlLookupProvider;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Recommendation\Recommendation;
use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WishlistItemController extends Controller
{
    public function __construct(
        protected WishlistItemEvaluator $evaluator,
        protected MonitoringScheduler $scheduler,
        protected ProductImporter $importer,
    ) {}

    public function index(Request $request, WishlistFilter $filter): Response
    {
        $user = $request->user();
        $input = FilterInput::from($request->except('page'));
        if (! $input->has('status')) {
            $input->values['status'] = 'active';
        }

        $query = WishlistItem::query()->with(['product.brand', 'product.category', 'wishlist', 'bestOffer.retailer', 'bestOffer.retailerProduct']);
        $items = $filter->apply($query, $input, $user)->paginate(24)->withQueryString();

        return Inertia::render('Wishlist/Index', [
            'items' => $items->through(fn ($i) => Present::item($i)),
            'filters' => $input->values,
            'sorts' => WishlistFilter::SORTS,
            'collections' => $user->wishlists()->withCount(['items' => fn ($q) => $q->where('status', 'active')])->get(),
            'counts' => [
                'active' => $user->wishlistItems()->where('status', 'active')->count(),
                'paused' => $user->wishlistItems()->where('status', 'paused')->count(),
                'purchased' => $user->wishlistItems()->where('status', 'purchased')->count(),
            ],
            'filterOptions' => $this->filterOptions($user),
            'savedFilters' => SavedFilter::where('user_id', $user->id)->where('context', 'wishlist')->orderBy('name')->get(['id', 'name', 'filters']),
            'view' => $user->preferences()->wishlist_view,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Wishlist/Create', [
            'collections' => $user->wishlists()->get(['id', 'name']),
            'categories' => Present::categoryTree(),
            'retailers' => Retailer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'currency' => $user->preferences()->currency,
                'country_code' => $user->preferences()->country_code,
                'monitoring_frequency' => $user->preferences()->default_monitoring_frequency,
            ],
            'frequencies' => array_keys(Product::FREQUENCIES),
            'initialQuery' => $request->string('q')->toString(),
            'initialMethod' => $request->string('method')->toString() ?: 'search',
        ]);
    }

    public function store(StoreWishlistItemRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($data['method'] === 'manual') {
            $product = $this->importer->createManual($data);
            $variant = null;
        } else {
            $candidate = LookupController::resolveToken($user->id, $data['candidate_token'])
                ?? throw ValidationException::withMessages(['candidate_token' => 'This search result has expired. Please search again.']);
            $product = $this->importer->importCandidate($candidate, $data['category_id'] ?? null);
            $data['source_url'] = $candidate->url;
            $data['currency'] ??= $candidate->currency;
        }

        $variant = $this->importer->variant($product, $data['preferred_size'] ?? null, $data['preferred_color'] ?? null,
            in_array($data['preferred_condition'] ?? 'new', ['new', 'any'], true) ? 'new' : $data['preferred_condition']);

        $existing = WishlistItem::where('user_id', $user->id)->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)->first();
        if ($existing) {
            return redirect()->route('wishlist.show', $existing)->with('info', 'This product is already on your wishlist.');
        }

        $prefs = $user->preferences();
        $item = WishlistItem::create(array_merge($this->preferenceAttributes($data), [
            'user_id' => $user->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'currency' => $data['currency'] ?? $prefs->currency,
            'country_code' => $data['country_code'] ?? $prefs->country_code,
            'monitoring_frequency' => $data['monitoring_frequency'] ?? $prefs->default_monitoring_frequency,
            'source_url' => $data['source_url'] ?? $data['product_url'] ?? null,
            'status' => 'active',
        ]));

        AlertEvaluator::syncDefaultAlerts($item);
        $this->evaluator->evaluate($item);

        // Enter the monitoring queue immediately (shared with other users watching the same product)
        if ($item->monitoring_frequency !== 'manual' || ! $product->last_checked_at) {
            $this->scheduler->dispatch($product, 'import');
        }

        return redirect()->route('wishlist.show', $item)->with('success', 'Added to your wishlist. Monitoring has started.');
    }

    public function show(Request $request, WishlistItem $item, PriceStatistics $statistics, DealIndicatorService $indicators): Response
    {
        $this->authorize('view', $item);
        $user = $request->user();
        $item->load(['product.brand', 'product.category.parent', 'wishlist', 'alerts', 'bestOffer.retailer', 'bestOffer.retailerProduct']);
        $context = UserContext::forUser($user);
        $analysis = $this->evaluator->analyze($item, $context);
        $product = $item->product;

        // Excluded retailers are still listed (greyed out) so users can re-include them
        $excluded = app(DealCalculator::class)->evaluateItem($item, new UserContext(
            $context->countryCode, $context->region, $context->currency, $context->taxRateOverride,
            $context->membershipRetailerIds, $context->firstTimeRetailerIds, [], $context->preferredRetailerIds,
        ), true)->filter(fn (OfferEvaluation $e) => in_array($e->offer->retailer_id, $context->excludedRetailerIds, true));

        $retailerIds = $product->offers()->pluck('retailer_id')->unique();
        $range = (int) $request->integer('range', 90);
        $days = $range > 0 ? min($range, 3650) : null;

        return Inertia::render('Wishlist/Show', [
            'item' => Present::item($item),
            'comparison' => $analysis['evaluations']->map->toArray()->values(),
            'excludedOffers' => $excluded->map->toArray()->values(),
            'excludedRetailerIds' => $context->excludedRetailerIds,
            'stats' => $analysis['stats'],
            'allTimeStats' => $statistics->forProduct($product, null),
            'indicator' => $analysis['indicator'],
            'recommendation' => $analysis['recommendation']->toArray(),
            'history' => [
                'series' => $statistics->series($product, $days),
                'retailers' => $statistics->series($product, $days, true),
                'range' => $range,
            ],
            'codes' => PromotionalCode::usable()->with('retailer')->whereIn('retailer_id', $retailerIds)->orderBy('expires_at')->get()->map(fn ($c) => Present::code($c)),
            'cashback' => CashbackOffer::usable()->with(['provider', 'retailer'])->whereIn('retailer_id', $retailerIds)->orderByDesc('rate')->get()
                ->map(fn ($c) => ['id' => $c->id, 'provider' => $c->provider->name, 'retailer' => $c->retailer->name, 'rate' => $c->describeRate(),
                    'max_cashback' => Present::money($c->max_cashback), 'requirements' => $c->requirements, 'expires_at' => $c->expires_at?->toIso8601String(),
                    'verification_status' => $c->verification_status, 'is_demo' => $c->is_demo]),
            'alerts' => $item->alerts->map(fn ($a) => $a->only(['id', 'type', 'threshold_price', 'threshold_pct', 'is_active', 'last_triggered_at'])),
            'listings' => $product->retailerProducts()->with('retailer:id,name')->get()
                ->map(fn ($l) => ['id' => $l->id, 'retailer' => $l->retailer->name, 'url' => $l->url, 'match_status' => $l->match_status,
                    'match_notes' => $l->match_notes, 'last_error' => $l->last_error, 'last_checked_at' => $l->last_checked_at?->toIso8601String(),
                    'source_provider' => $l->source_provider]),
            'monitoring' => MonitoringJob::where('product_id', $product->id)->latest()->limit(5)
                ->get(['id', 'status', 'trigger', 'offers_checked', 'offers_updated', 'error', 'created_at', 'finished_at']),
            'collections' => $user->wishlists()->get(['id', 'name']),
            'labels' => ['indicators' => DealIndicatorService::LABELS],
        ]);
    }

    public function edit(Request $request, WishlistItem $item): Response
    {
        $this->authorize('update', $item);
        $item->load('product.brand', 'wishlist');

        return Inertia::render('Wishlist/Edit', [
            'item' => Present::item($item),
            'collections' => $request->user()->wishlists()->get(['id', 'name']),
            'retailers' => Retailer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'selectedRetailers' => $item->preferred_retailer_ids ?? [],
            'frequencies' => array_keys(Product::FREQUENCIES),
        ]);
    }

    public function update(WishlistItemRequest $request, WishlistItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $data = $request->validated();
        $item->fill($this->preferenceAttributes($data));
        foreach (['currency', 'country_code', 'monitoring_frequency'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $item->{$key} = $data[$key];
            }
        }
        $item->save();
        AlertEvaluator::syncDefaultAlerts($item);
        $this->evaluator->evaluate($item);
        $this->syncProductSchedule($item->product);

        return back()->with('success', 'Preferences saved.');
    }

    public function destroy(WishlistItem $item): RedirectResponse
    {
        $this->authorize('delete', $item);
        $product = $item->product;
        $item->delete();
        $this->syncProductSchedule($product);

        return redirect()->route('wishlist.index')->with('success', 'Removed from your wishlist.');
    }

    public function refresh(WishlistItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $job = $this->scheduler->dispatch($item->product, 'manual');

        return back()->with($job ? 'success' : 'info', $job ? 'Refresh queued. Prices will update shortly.' : 'A refresh is already in progress for this product.');
    }

    public function purchase(Request $request, WishlistItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $data = $request->validate([
            'price_paid' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'retailer_id' => ['nullable', 'integer', 'exists:retailers,id'],
            'purchased_on' => ['nullable', 'date', 'before_or_equal:today'],
            'promo_code_used' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reference = $item->reference_price ?? $item->product->reference_price;
        Purchase::create([
            'user_id' => $item->user_id,
            'wishlist_item_id' => $item->id,
            'product_id' => $item->product_id,
            'retailer_id' => $data['retailer_id'] ?? $item->bestOffer?->retailer_id,
            'price_paid' => $data['price_paid'],
            'currency' => $item->currency,
            'reference_price' => $reference,
            'savings_amount' => $reference ? max(0, (float) $reference * $item->quantity - (float) $data['price_paid']) : null,
            'promo_code_used' => $data['promo_code_used'] ?? null,
            'cashback_expected' => $item->best_cashback_amount,
            'purchased_on' => $data['purchased_on'] ?? now()->toDateString(),
            'notes' => $data['notes'] ?? null,
        ]);
        $item->forceFill(['status' => 'purchased', 'purchased_at' => now()])->save();
        $this->syncProductSchedule($item->product);

        return back()->with('success', 'Marked as purchased. Monitoring has stopped for this item.');
    }

    public function toggleMonitoring(WishlistItem $item): RedirectResponse
    {
        $this->authorize('update', $item);
        $item->status = $item->status === 'paused' ? 'active' : 'paused';
        $item->save();
        $this->syncProductSchedule($item->product);

        return back()->with('success', $item->status === 'paused' ? 'Monitoring paused.' : 'Monitoring resumed.');
    }

    /** Add another retailer's listing for the same product (used for comparisons). */
    public function addListing(Request $request, WishlistItem $item, ProviderRegistry $registry, UrlGuard $guard): RedirectResponse
    {
        $this->authorize('update', $item);
        $data = $request->validate(['url' => ['required', 'url:http,https', 'max:2000']]);
        try {
            $guard->validate($data['url']);
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        foreach ($registry->implementing(ProductUrlLookupProvider::class) as $provider) {
            if (! $provider->supportsUrl($data['url'])) {
                continue;
            }
            try {
                $candidate = $provider->lookupUrl($data['url']);
                $listing = $this->importer->attachListing($item->product, $candidate, verifyMatch: true);
                $this->evaluator->evaluate($item);

                return back()->with($listing?->match_status === 'matched' ? 'success' : 'info', match ($listing?->match_status) {
                    'matched' => 'Retailer listing added to the comparison.',
                    'needs_review' => 'Listing saved but it may not be the same product, so it is excluded from comparisons until reviewed.',
                    default => 'This listing does not appear to be an equivalent product and was not added to comparisons.',
                });
            } catch (ProviderException $e) {
                throw ValidationException::withMessages(['url' => $e->getMessage()]);
            }
        }

        throw ValidationException::withMessages(['url' => 'No configured data source can read this URL.']);
    }

    protected function preferenceAttributes(array $data): array
    {
        return collect($data)->only([
            'wishlist_id', 'preferred_size', 'preferred_color', 'preferred_condition', 'quantity', 'known_price',
            'target_price', 'max_price', 'desired_purchase_date', 'preferred_retailer_ids', 'notes',
        ])->map(fn ($v, $k) => $k === 'quantity' ? ($v ?: 1) : ($k === 'preferred_condition' ? ($v ?: 'new') : $v))->all();
    }

    protected function syncProductSchedule(?Product $product): void
    {
        if (! $product) {
            return;
        }
        $monitor = app(ProductMonitor::class);
        $frequency = $monitor->effectiveFrequency($product);
        $product->forceFill([
            'monitoring_frequency' => $frequency,
            'next_check_at' => $frequency === 'manual' ? null
                : ($product->last_checked_at ? $product->last_checked_at->copy()->addMinutes(Product::frequencyMinutes($frequency)) : now()),
        ])->save();
    }

    public function filterOptions($user): array
    {
        $productIds = $user->wishlistItems()->pluck('product_id');

        return [
            'categories' => Present::categoryTree(),
            'brands' => Brand::whereIn('id', Product::whereIn('id', $productIds)->pluck('brand_id'))->orderBy('name')->get(['id', 'name']),
            'retailers' => Retailer::whereIn('id', RetailerOffer::whereIn('product_id', $productIds)->pluck('retailer_id'))->orderBy('name')->get(['id', 'name']),
            'tags' => RetailerOffer::TAGS,
            'indicators' => DealIndicatorService::LABELS,
            'recommendations' => Recommendation::LABELS,
        ];
    }
}
