<?php

namespace App\Services\Providers;

use App\Services\Providers\Contracts\DataProviderContract;

abstract class AbstractProvider implements DataProviderContract
{
    public function __construct(protected array $config = [])
    {
    }

    public function name(): string
    {
        return $this->config['name'] ?? $this->key();
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function configurationHint(): string
    {
        return '';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        $caps = [];
        $map = [
            Contracts\ProductDiscoveryProvider::class => self::CAP_DISCOVERY,
            Contracts\ProductUrlLookupProvider::class => self::CAP_URL_LOOKUP,
            Contracts\RetailerPricingProvider::class => self::CAP_PRICING,
            Contracts\PromoCodeProvider::class => self::CAP_PROMO_CODES,
            Contracts\CashbackSourceProvider::class => self::CAP_CASHBACK,
            Contracts\LocalInventoryProvider::class => self::CAP_LOCAL_INVENTORY,
            Contracts\HistoricalPricingProvider::class => self::CAP_HISTORY,
        ];
        foreach ($map as $interface => $cap) {
            if ($this instanceof $interface) {
                $caps[] = $cap;
            }
        }

        return $caps;
    }

    /** Map schema.org / free-text availability to internal values. */
    public static function normalizeAvailability(?string $value): string
    {
        $v = strtolower((string) $value);

        return match (true) {
            $v === '' => 'unknown',
            str_contains($v, 'outofstock'), str_contains($v, 'out of stock'), str_contains($v, 'out_of_stock'),
            str_contains($v, 'soldout'), str_contains($v, 'discontinued') => 'out_of_stock',
            str_contains($v, 'limited'), str_contains($v, 'low') => 'low_stock',
            str_contains($v, 'preorder'), str_contains($v, 'presale') => 'preorder',
            str_contains($v, 'backorder') => 'backorder',
            str_contains($v, 'instock'), str_contains($v, 'in stock'), str_contains($v, 'in_stock'),
            str_contains($v, 'instoreonly'), str_contains($v, 'onlineonly'), str_contains($v, 'available') => 'in_stock',
            default => 'unknown',
        };
    }

    public static function normalizeCondition(?string $value): string
    {
        $v = strtolower((string) $value);

        return match (true) {
            str_contains($v, 'refurb') => 'refurbished',
            str_contains($v, 'used'), str_contains($v, 'pre-owned'), str_contains($v, 'secondhand') => 'used',
            str_contains($v, 'damaged') => 'damaged',
            default => 'new',
        };
    }
}
