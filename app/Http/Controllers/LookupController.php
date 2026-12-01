<?php

namespace App\Http\Controllers;

use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Contracts\ProductUrlLookupProvider;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Product search (Method A) and product URL extraction (Method B).
 * Results are cached server-side and referenced by token, so the price/identity data a user
 * saves always comes from the provider — never from client-submitted values.
 */
class LookupController extends Controller
{
    public function __construct(protected ProviderRegistry $registry)
    {
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['query' => ['required', 'string', 'min:2', 'max:160']]);
        $prefs = $request->user()->preferences();
        $context = new SearchContext($prefs->country_code ?: 'US', $prefs->currency ?: 'USD', 12, $prefs->postal_code);

        $results = [];
        $sources = [];
        foreach ($this->registry->implementing(ProductDiscoveryProvider::class) as $provider) {
            try {
                $found = $provider->search($data['query'], $context);
                $sources[] = ['key' => $provider->key(), 'name' => $provider->name(), 'status' => 'ok', 'count' => count($found), 'is_demo' => $provider->isDemo()];
                $results = array_merge($results, $found);
            } catch (ProviderException $e) {
                $sources[] = ['key' => $provider->key(), 'name' => $provider->name(), 'status' => 'error', 'message' => $e->getMessage(), 'is_demo' => $provider->isDemo()];
            }
        }

        return response()->json([
            'results' => array_map(fn ($c) => $this->tokenize($request, $c), $results),
            'sources' => $sources,
        ]);
    }

    public function url(Request $request, UrlGuard $guard): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2000', 'url:http,https']]);

        try {
            $guard->validate($data['url']);
        } catch (UnsafeUrlException $e) {
            return response()->json(['message' => 'This URL cannot be used: '.$e->getMessage()], 422);
        }

        $providers = array_filter($this->registry->implementing(ProductUrlLookupProvider::class), fn ($p) => $p->supportsUrl($data['url']));
        $errors = [];
        foreach ($providers as $provider) {
            try {
                $candidate = $provider->lookupUrl($data['url']);

                return response()->json(['result' => $this->tokenize($request, $candidate), 'source' => $provider->name()]);
            } catch (ProviderException $e) {
                $errors[] = $e->getMessage();
            }
        }

        return response()->json([
            'message' => $errors ? $errors[0] : 'No configured data source can read this URL.',
            'suggest_manual' => true,
        ], 422);
    }

    protected function tokenize(Request $request, ProductCandidate $candidate): array
    {
        $token = Str::random(40);
        Cache::put('lookup:'.$request->user()->id.':'.$token, $candidate->toArray(), now()->addHour());

        return array_merge($candidate->toArray(), [
            'token' => $token,
            'discount_pct' => $candidate->discountPct(),
        ]);
    }

    public static function resolveToken(int $userId, string $token): ?ProductCandidate
    {
        $data = Cache::get('lookup:'.$userId.':'.$token);

        return $data ? ProductCandidate::fromArray($data) : null;
    }
}
