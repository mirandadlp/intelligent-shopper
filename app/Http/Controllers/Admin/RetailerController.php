<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Retailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RetailerController extends Controller
{
    public function index(Request $request): Response
    {
        $retailers = Retailer::withCount(['offers', 'promotionalCodes', 'locations'])
            ->when($request->string('q')->toString(), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('domain', 'like', "%{$t}%")))
            ->orderBy('name')
            ->paginate(25)->withQueryString()
            ->through(fn (Retailer $r) => $r->only([
                'id', 'name', 'domain', 'country_code', 'currency', 'is_authorized', 'is_marketplace', 'has_online', 'has_in_store',
                'offers_pickup', 'offers_same_day', 'ships_internationally', 'loyalty_program', 'affiliate_network', 'is_active', 'is_demo',
                'offers_count', 'promotional_codes_count', 'locations_count',
            ]) + [
                'ships_to' => implode(', ', $r->ships_to ?? []),
                'free_shipping_threshold' => $r->free_shipping_threshold !== null ? (float) $r->free_shipping_threshold : null,
                'standard_shipping_cost' => $r->standard_shipping_cost !== null ? (float) $r->standard_shipping_cost : null,
            ]);

        return Inertia::render('Admin/Retailers', [
            'retailers' => $retailers,
            'filters' => $request->only('q'),
            'currencies' => config('currency.supported'),
        ]);
    }

    protected function validated(Request $request, ?Retailer $retailer = null): array
    {
        $request->merge(['domain' => strtolower(preg_replace('/^www\./i', '', trim((string) $request->input('domain'))))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'domain' => ['required', 'string', 'max:190', 'regex:/^(?=.{1,190}$)([a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::unique('retailers', 'domain')->ignore($retailer?->id)],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'is_authorized' => ['boolean'], 'is_marketplace' => ['boolean'], 'has_online' => ['boolean'], 'has_in_store' => ['boolean'],
            'offers_pickup' => ['boolean'], 'offers_same_day' => ['boolean'], 'ships_internationally' => ['boolean'], 'is_active' => ['boolean'],
            'ships_to' => ['nullable', 'string', 'max:1000', 'regex:/^[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*$/'],
            'free_shipping_threshold' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'standard_shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'loyalty_program' => ['nullable', 'string', 'max:160'],
            'affiliate_network' => ['nullable', 'string', 'max:60'],
        ], ['domain.regex' => 'Enter a valid host name, e.g. example.com.', 'ships_to.regex' => 'Use comma-separated two-letter country codes, e.g. US, CA.']);

        $data['country_code'] = strtoupper($data['country_code']);
        $data['currency'] = strtoupper($data['currency']);
        $data['ships_to'] = ! empty($data['ships_to'])
            ? array_values(array_unique(array_map(fn ($c) => strtoupper(trim($c)), explode(',', $data['ships_to'])))) : null;

        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $slug = Str::slug($data['domain']);
        Retailer::create($data + ['slug' => Retailer::where('slug', $slug)->exists() ? $slug.'-'.Str::random(4) : $slug]);

        return back()->with('success', 'Retailer created.');
    }

    public function update(Request $request, Retailer $retailer): RedirectResponse
    {
        $retailer->update($this->validated($request, $retailer));

        return back()->with('success', 'Retailer updated.');
    }

    public function destroy(Retailer $retailer): RedirectResponse
    {
        $retailer->delete();

        return back()->with('success', 'Retailer deleted with its listings, offers and codes.');
    }
}
