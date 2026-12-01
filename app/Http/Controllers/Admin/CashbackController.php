<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashbackOffer;
use App\Models\CashbackProvider;
use App\Models\Retailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CashbackController extends Controller
{
    public function index(Request $request): Response
    {
        $offers = CashbackOffer::with(['provider:id,name', 'retailer:id,name'])
            ->when($request->integer('provider_id'), fn ($q, $id) => $q->where('cashback_provider_id', $id))
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->whereHas('retailer', fn ($r) => $r->where('name', 'like', "%{$t}%")))
            ->orderByDesc('updated_at')
            ->paginate(25)->withQueryString()
            ->through(fn (CashbackOffer $o) => [
                'id' => $o->id, 'cashback_provider_id' => $o->cashback_provider_id, 'provider' => $o->provider?->name,
                'retailer_id' => $o->retailer_id, 'retailer' => $o->retailer?->name, 'rate_type' => $o->rate_type,
                'rate' => (float) $o->rate, 'rate_label' => $o->describeRate(), 'previous_rate' => $o->previous_rate !== null ? (float) $o->previous_rate : null,
                'max_cashback' => $o->max_cashback !== null ? (float) $o->max_cashback : null, 'currency' => $o->currency,
                'requirements' => $o->requirements, 'exclusions' => $o->exclusions, 'requires_membership' => $o->requires_membership,
                'new_members_only' => $o->new_members_only, 'starts_at' => $o->starts_at?->format('Y-m-d\TH:i'),
                'expires_at' => $o->expires_at?->format('Y-m-d\TH:i'), 'verification_status' => $o->verification_status,
                'source_url' => $o->source_url, 'last_verified_at' => $o->last_verified_at?->toIso8601String(), 'is_demo' => $o->is_demo,
            ]);

        return Inertia::render('Admin/Cashback', [
            'offers' => $offers,
            'providers' => CashbackProvider::withCount('offers')->orderBy('name')->get(),
            'retailers' => Retailer::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['provider_id', 'q']),
            'statuses' => PromotionalCodeController::STATUSES,
        ]);
    }

    protected function validated(Request $request, ?CashbackOffer $offer = null): array
    {
        $data = $request->validate([
            'cashback_provider_id' => ['required', 'integer', 'exists:cashback_providers,id'],
            'retailer_id' => ['required', 'integer', 'exists:retailers,id',
                Rule::unique('cashback_offers')->where('cashback_provider_id', $request->input('cashback_provider_id'))->ignore($offer?->id)],
            'rate_type' => ['required', Rule::in(['percent', 'fixed'])],
            'rate' => ['required', 'numeric', 'min:0', Rule::when($request->input('rate_type') === 'percent', ['max:100'], ['max:999999'])],
            'max_cashback' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'exclusions' => ['nullable', 'string', 'max:2000'],
            'requires_membership' => ['boolean'],
            'new_members_only' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'verification_status' => ['required', Rule::in(PromotionalCodeController::STATUSES)],
            'source_url' => ['nullable', 'url:http,https', 'max:1000'],
        ], ['retailer_id.unique' => 'This provider already has a cashback offer for that retailer.']);
        $data['currency'] = strtoupper($data['currency']);

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        CashbackOffer::create($this->validated($request) + ['last_verified_at' => now()]);

        return back()->with('success', 'Cashback offer created.');
    }

    public function update(Request $request, CashbackOffer $offer): RedirectResponse
    {
        $data = $this->validated($request, $offer);
        if ((float) $data['rate'] !== (float) $offer->rate) {
            $data['previous_rate'] = $offer->rate;
        }
        $offer->update($data + ['last_verified_at' => now()]);

        return back()->with('success', 'Cashback offer updated.');
    }

    public function destroy(CashbackOffer $offer): RedirectResponse
    {
        $offer->delete();

        return back()->with('success', 'Cashback offer deleted.');
    }

    public function storeProvider(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:cashback_providers,name'],
            'type' => ['required', Rule::in(['portal', 'loyalty', 'card'])],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'payout_terms' => ['nullable', 'string', 'max:500'],
        ]);
        $slug = Str::slug($data['name']);
        CashbackProvider::create($data + [
            'slug' => CashbackProvider::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug,
            'integration_status' => 'not_configured',
        ]);

        return back()->with('success', 'Cashback provider added.');
    }
}
