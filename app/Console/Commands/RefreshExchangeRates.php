<?php

namespace App\Console\Commands;

use App\Models\ExchangeRate;
use App\Services\Currency\CurrencyConverter;
use App\Services\Security\UrlGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Loads exchange rates. With EXCHANGE_RATES_URL set, expects JSON like {"rates": {"EUR": 0.92, ...}}
 * relative to USD; otherwise stores the configured fallback rates.
 */
class RefreshExchangeRates extends Command
{
    protected $signature = 'currency:refresh';

    protected $description = 'Refresh currency exchange rates';

    public function handle(CurrencyConverter $converter, UrlGuard $guard): int
    {
        $base = config('currency.base', 'USD');
        $rates = config('currency.fallback_rates');
        $source = 'config';
        if ($url = config('currency.rates_endpoint')) {
            try {
                $guard->validate($url);
                $remote = Http::timeout(10)->get($url)->throw()->json('rates');
                if (is_array($remote) && $remote) {
                    $rates = array_intersect_key($remote, array_flip(config('currency.supported'))) + $rates;
                    $source = parse_url($url, PHP_URL_HOST);
                }
            } catch (\Throwable $e) {
                $this->warn('Remote rates unavailable, using fallback: '.$e->getMessage());
            }
        }
        foreach ($rates as $quote => $rate) {
            ExchangeRate::updateOrCreate(['base' => $base, 'quote' => $quote], ['rate' => $rate, 'source' => $source, 'fetched_at' => now()]);
        }
        $converter->flush();
        $this->info('Stored '.count($rates).' rates from '.$source.'.');

        return self::SUCCESS;
    }
}
