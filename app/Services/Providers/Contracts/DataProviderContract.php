<?php

namespace App\Services\Providers\Contracts;

/** Common surface implemented by every external data provider adapter. */
interface DataProviderContract
{
    public const CAP_DISCOVERY = 'discovery';

    public const CAP_URL_LOOKUP = 'url_lookup';

    public const CAP_PRICING = 'pricing';

    public const CAP_PROMO_CODES = 'promo_codes';

    public const CAP_CASHBACK = 'cashback';

    public const CAP_LOCAL_INVENTORY = 'local_inventory';

    public const CAP_HISTORY = 'history';

    public function key(): string;

    public function name(): string;

    /** @return array<int, string> */
    public function capabilities(): array;

    /** Whether required credentials / settings are present. */
    public function isConfigured(): bool;

    /** Human readable reason when not configured. */
    public function configurationHint(): string;

    public function isDemo(): bool;
}
