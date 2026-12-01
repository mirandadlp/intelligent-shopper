<?php

namespace App\Services\Providers\DataForSeo;

use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\Exceptions\ProviderException;

/**
 * DataForSEO Merchant API placeholder. DataForSEO's Google Shopping endpoints are asynchronous
 * (task_post → task_get), which fits a queued workflow; the adapter is registered so its
 * connection status is visible, but search is not implemented until credentials are available.
 */
class DataForSeoProvider extends AbstractProvider implements ProductDiscoveryProvider
{
    public function key(): string
    {
        return 'dataforseo';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['login']) && ! empty($this->config['password']);
    }

    public function configurationHint(): string
    {
        return 'Requires a paid DataForSEO account (DATAFORSEO_LOGIN / DATAFORSEO_PASSWORD). Adapter not yet implemented.';
    }

    public function search(string $query, SearchContext $context): array
    {
        throw new ProviderException('The DataForSEO adapter is not implemented yet.');
    }
}
