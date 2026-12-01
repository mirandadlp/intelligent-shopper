<?php

namespace App\Services\Monitoring;

use App\Models\CashbackOffer;
use App\Models\CashbackProvider;
use App\Models\MonitoringJob;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\RetailerProduct;
use App\Models\WishlistItem;
use App\Services\Catalog\ProductMatcher;
use App\Services\Deal\DealIndicatorService;
use App\Services\Deal\PriceStatistics;
use App\Services\Deal\UserContext;
use App\Services\Providers\Contracts\CashbackSourceProvider;
use App\Services\Providers\Contracts\PromoCodeProvider;
use App\Services\Providers\Contracts\RetailerPricingProvider;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\RateLimitedException;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs one monitoring pass for a product (shared by every user watching it):
 *  1. retrieve updated listing data   2. verify product/variant match   3. compare prices
 *  4. refresh promo codes             5. refresh cashback               6. update stock
 *  7. compute effective prices        8. store observations             9. evaluate targets
 * 10. generate notifications
 */
class ProductMonitor
{
    public function __construct(
        protected ProviderRegistry $registry,
        protected OfferRecorder $recorder,
        protected ProductMatcher $matcher,
        protected WishlistItemEvaluator $evaluator,
        protected AlertEvaluator $alerts,
        protected PriceStatistics $statistics,
        protected DealIndicatorService $indicators,
    ) {}

    public function run(Product $product, ?MonitoringJob $job = null): MonitoringJob
    {
        $job ??= MonitoringJob::create(['product_id' => $product->id, 'trigger' => 'manual', 'status' => 'queued']);
        $job->forceFill(['status' => 'running', 'started_at' => now(), 'attempts' => $job->attempts + 1])->save();
        $product->forceFill(['monitoring_status' => 'running'])->save();

        $items = WishlistItem::with(['user', 'product', 'alerts'])->where('product_id', $product->id)->where('status', 'active')->get();
        $before = $items->mapWithKeys(fn ($i) => [$i->id => AlertEvaluator::snapshot($i)]);

        $details = ['listings' => []];
        $checked = $updated = $observations = 0;
        $errors = [];
        $rateLimited = null;

        $pricing = $this->registry->implementing(RetailerPricingProvider::class);
        $listings = RetailerProduct::with(['retailer', 'offer', 'product'])->where('product_id', $product->id)
            ->where('is_active', true)->where('match_status', '!=', 'rejected')->get();

        foreach ($listings as $listing) {
            $provider = collect($pricing)->first(fn (RetailerPricingProvider $p) => $p->key() === $listing->source_provider && $p->supportsListing($listing))
                ?? collect($pricing)->first(fn (RetailerPricingProvider $p) => $p->supportsListing($listing));
            if (! $provider) {
                $details['listings'][] = ['id' => $listing->id, 'result' => 'no_provider'];

                continue;
            }
            $checked++;
            try {
                $data = $provider->fetchOffer($listing);

                // Step 2: confirm the listing still represents the same product / variant
                if ($data->title || $data->gtin) {
                    $match = $this->matcher->match($product, $data->title, $data->gtin, $data->mpn, null, $data->condition, 'any');
                    if ($match->status === 'rejected' && $listing->match_status === 'matched' && $listing->match_confidence < 1.0) {
                        $listing->forceFill(['match_status' => 'needs_review', 'match_notes' => implode(' ', $match->notes)])->save();
                        $details['listings'][] = ['id' => $listing->id, 'result' => 'match_review', 'notes' => $match->notes];

                        continue;
                    }
                }

                $result = $this->recorder->record($listing, $data);
                $updated++;
                $observations += $result['observation_recorded'] ? 1 : 0;
                $details['listings'][] = ['id' => $listing->id, 'result' => 'ok', 'price' => $data->price, 'changed' => $result['price_changed']];
            } catch (RateLimitedException $e) {
                $rateLimited = $e;
                $details['listings'][] = ['id' => $listing->id, 'result' => 'rate_limited'];
                break;
            } catch (ProviderException $e) {
                $errors[] = $e->getMessage();
                $listing->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500), 'last_checked_at' => now()])->save();
                $details['listings'][] = ['id' => $listing->id, 'result' => 'error', 'error' => $e->getMessage(), 'retryable' => $e->retryable];
                if ($e->retryable && $listings->count() === 1) {
                    $rateLimited = $e; // let the job retry with backoff
                }
            } catch (Throwable $e) {
                Log::error('Monitoring listing failed', ['listing' => $listing->id, 'exception' => $e]);
                $errors[] = 'Unexpected error.';
                $details['listings'][] = ['id' => $listing->id, 'result' => 'error', 'error' => 'Unexpected error'];
            }
        }

        // Steps 4–5: refresh promotional codes and cashback from authorized feeds (if any are configured)
        $retailers = $listings->pluck('retailer')->filter()->unique('id');
        $details['promo_codes'] = $this->refreshPromoCodes($retailers);
        $details['cashback'] = $this->refreshCashback($retailers);

        // Steps 6 & 8 done by recorder; update product summary
        $this->recorder->refreshProductSummary($product);
        $product->refresh();

        // Steps 7, 9, 10 per watching user
        $stats = $this->statistics->forProduct($product, null);
        $notifications = 0;
        $offerIds = $product->offers()->pluck('id')->all();
        foreach ($items as $item) {
            try {
                $item->setRelation('product', $product);
                $this->evaluator->evaluate($item, UserContext::forUser($item->user));
                $lowest = $this->indicators->hasSufficientHistory($stats) && $item->best_price !== null
                    && $stats['min'] !== null && (float) $item->best_price <= $stats['min'];
                $notifications += $this->alerts->evaluate($item->fresh(['product', 'user', 'alerts', 'bestOffer.retailer']), $before[$item->id],
                    ['offer_ids' => $offerIds, 'is_lowest_recorded' => $lowest]);
            } catch (Throwable $e) {
                Log::error('Wishlist evaluation failed', ['item' => $item->id, 'exception' => $e]);
            }
        }

        $failedAll = $checked > 0 && $updated === 0;
        $status = match (true) {
            $rateLimited !== null && $updated === 0 => 'failed',
            $checked === 0 => 'skipped',
            $failedAll => 'failed',
            $errors !== [] => 'partial',
            default => 'succeeded',
        };

        $frequency = $this->effectiveFrequency($product);
        $product->forceFill([
            'last_checked_at' => now(),
            'monitoring_status' => $status === 'failed' ? 'error' : 'ok',
            'consecutive_failures' => $status === 'failed' ? $product->consecutive_failures + 1 : 0,
            'monitoring_frequency' => $frequency,
            'next_check_at' => $this->nextCheckAt($frequency, $status === 'failed' ? $product->consecutive_failures + 1 : 0),
        ])->save();

        $job->forceFill([
            'status' => $status,
            'offers_checked' => $checked,
            'offers_updated' => $updated,
            'observations_recorded' => $observations,
            'notifications_created' => $notifications,
            'error' => $errors ? mb_substr(implode(' | ', array_unique($errors)), 0, 2000) : null,
            'details' => $details,
            'finished_at' => now(),
        ])->save();

        if ($rateLimited !== null && $updated === 0) {
            throw $rateLimited;
        }

        return $job;
    }

    /** The most frequent schedule requested by any active watcher (manual-only if all are manual). */
    public function effectiveFrequency(Product $product): string
    {
        $frequencies = WishlistItem::where('product_id', $product->id)->where('status', 'active')->pluck('monitoring_frequency')->unique();
        $minutes = $frequencies->map(fn ($f) => Product::frequencyMinutes($f))->filter();
        if ($minutes->isEmpty()) {
            return $frequencies->isEmpty() ? 'daily' : 'manual';
        }
        $min = $minutes->min();

        return array_search($min, Product::FREQUENCIES, true) ?: 'daily';
    }

    public function nextCheckAt(string $frequency, int $failures = 0): ?Carbon
    {
        $minutes = Product::frequencyMinutes($frequency);
        if ($minutes === null) {
            return null;
        }
        if ($failures > 0) {
            // exponential backoff for repeatedly failing products, capped at one week
            $minutes = min(10080, $minutes * (2 ** min($failures, 6)));
        }

        return now()->addMinutes($minutes);
    }

    protected function refreshPromoCodes($retailers): int
    {
        $count = 0;
        foreach ($this->registry->implementing(PromoCodeProvider::class) as $provider) {
            foreach ($retailers as $retailer) {
                try {
                    foreach ($provider->fetchCodes($retailer) as $code) {
                        PromotionalCode::updateOrCreate(['retailer_id' => $retailer->id, 'code' => $code->code], [
                            'title' => $code->title, 'discount_type' => $code->discountType, 'discount_value' => $code->discountValue,
                            'min_purchase' => $code->minPurchase, 'restrictions' => $code->restrictions, 'starts_at' => $code->startsAt,
                            'expires_at' => $code->expiresAt, 'source' => $provider->key(), 'source_url' => $code->sourceUrl,
                            'verification_status' => $code->verified ? 'verified' : 'unverified', 'last_checked_at' => now(),
                        ]);
                        $count++;
                    }
                } catch (ProviderException $e) {
                    Log::warning('Promo code refresh failed', ['provider' => $provider->key(), 'error' => $e->getMessage()]);
                }
            }
        }

        return $count;
    }

    protected function refreshCashback($retailers): int
    {
        $count = 0;
        foreach ($this->registry->implementing(CashbackSourceProvider::class) as $provider) {
            foreach ($retailers as $retailer) {
                try {
                    foreach ($provider->fetchCashback($retailer) as $cb) {
                        $cp = CashbackProvider::where('slug', $cb->providerSlug)->first();
                        if (! $cp) {
                            continue;
                        }
                        $existing = CashbackOffer::firstOrNew(['cashback_provider_id' => $cp->id, 'retailer_id' => $retailer->id]);
                        $existing->fill([
                            'previous_rate' => $existing->exists ? $existing->rate : null,
                            'rate' => $cb->rate, 'rate_type' => $cb->rateType, 'max_cashback' => $cb->maxCashback,
                            'requirements' => $cb->requirements, 'exclusions' => $cb->exclusions, 'expires_at' => $cb->expiresAt,
                            'source_url' => $cb->sourceUrl, 'verification_status' => 'verified', 'last_verified_at' => now(),
                        ])->save();
                        $count++;
                    }
                } catch (ProviderException $e) {
                    Log::warning('Cashback refresh failed', ['provider' => $provider->key(), 'error' => $e->getMessage()]);
                }
            }
        }

        return $count;
    }
}
