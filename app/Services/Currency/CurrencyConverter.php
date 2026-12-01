<?php

namespace App\Services\Currency;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Converts between currencies using stored exchange rates (exchange_rates table) with a
 * configurable fallback table. Rates are expressed as 1 base (USD) = x quote.
 */
class CurrencyConverter
{
    /** @var array<string, float>|null */
    protected ?array $rates = null;

    /** @return array<string, float> */
    public function rates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }
        $rates = (array) config('currency.fallback_rates', []);
        $stored = Cache::remember('currency:rates', 3600, function () {
            return Schema::hasTable('exchange_rates')
                ? ExchangeRate::where('base', config('currency.base', 'USD'))->pluck('rate', 'quote')->map(fn ($r) => (float) $r)->all()
                : [];
        });

        return $this->rates = array_merge($rates, $stored);
    }

    public function supports(string $currency): bool
    {
        return isset($this->rates()[strtoupper($currency)]);
    }

    /** Exchange rate to multiply an amount in $from by to get $to. */
    public function rate(string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        if ($from === $to) {
            return 1.0;
        }
        $rates = $this->rates();
        if (! isset($rates[$from], $rates[$to]) || $rates[$from] <= 0) {
            throw new InvalidArgumentException("No exchange rate available for {$from} → {$to}.");
        }

        return $rates[$to] / $rates[$from];
    }

    public function convert(float $amount, string $from, string $to): float
    {
        return round($amount * $this->rate($from, $to), 2);
    }

    public function flush(): void
    {
        $this->rates = null;
        Cache::forget('currency:rates');
    }
}
