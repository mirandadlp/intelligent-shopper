<?php

namespace App\Services\Providers;

use App\Models\DataProvider;
use App\Models\ProviderLog;
use App\Services\Providers\Contracts\DataProviderContract;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\RateLimitedException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Resolves configured provider adapters and wraps every outbound call with quota checks,
 * rate limiting, logging (provider_logs) and connection status tracking (data_providers).
 */
class ProviderRegistry
{
    /** @var array<string, DataProviderContract> */
    protected array $instances = [];

    /** @var array<string, DataProvider>|null */
    protected ?array $records = null;

    /** @return array<string, DataProviderContract> */
    public function all(): array
    {
        foreach (config('providers.providers', []) as $key => $config) {
            $this->instances[$key] ??= app()->make($config['class'], ['config' => array_merge($config, ['key' => $key])]);
        }

        return $this->instances;
    }

    public function get(string $key): ?DataProviderContract
    {
        return $this->all()[$key] ?? null;
    }

    /** Swap a provider implementation (used in tests). */
    public function set(string $key, DataProviderContract $provider): void
    {
        $this->instances[$key] = $provider;
    }

    public function isEnabled(DataProviderContract $provider): bool
    {
        $config = config('providers.providers.'.$provider->key(), []);
        if (! ($config['enabled'] ?? true)) {
            return false;
        }
        if ($provider->isDemo() && ! config('providers.demo_data_enabled')) {
            return false;
        }
        $record = $this->record($provider->key());
        if ($record && ! $record->is_enabled) {
            return false;
        }

        return $provider->isConfigured();
    }

    /**
     * Enabled + configured providers implementing the given interface, ordered by priority.
     *
     * @template T
     *
     * @param  class-string<T>  $interface
     * @return array<int, T>
     */
    public function implementing(string $interface): array
    {
        $providers = array_filter($this->all(), fn ($p) => $p instanceof $interface && $this->isEnabled($p));
        usort($providers, fn ($a, $b) => $this->priority($a) <=> $this->priority($b));

        return array_values($providers);
    }

    protected function priority(DataProviderContract $p): int
    {
        return (int) ($this->record($p->key())?->priority ?? config('providers.providers.'.$p->key().'.priority', 100));
    }

    /**
     * Execute a provider operation with rate limiting, quota enforcement and logging.
     *
     * @template R
     *
     * @param  Closure(): R  $callback
     * @return R
     */
    public function call(DataProviderContract $provider, string $operation, ?string $target, Closure $callback): mixed
    {
        $key = $provider->key();
        $config = config('providers.providers.'.$key, []);
        $record = $this->record($key);
        $rpm = (int) ($record?->requests_per_minute ?? $config['requests_per_minute'] ?? 30);
        $quota = $record?->daily_quota ?? $config['daily_quota'] ?? null;

        $limiterKey = 'provider:'.$key;
        if (RateLimiter::tooManyAttempts($limiterKey, max(1, $rpm))) {
            throw new RateLimitedException("{$provider->name()} rate limit reached.", RateLimiter::availableIn($limiterKey));
        }
        if ($quota !== null && $this->usedToday($key) >= (int) $quota) {
            throw new RateLimitedException("{$provider->name()} daily quota reached.", now()->secondsUntilEndOfDay() + 60);
        }
        RateLimiter::hit($limiterKey, 60);

        $started = microtime(true);
        $cost = (float) ($record?->cost_per_request ?? $config['cost_per_request'] ?? 0);
        try {
            $result = $callback();
            $this->log($provider, $operation, $target, true, null, $started, $cost);

            return $result;
        } catch (Throwable $e) {
            $status = $e instanceof RequestException ? $e->response?->status() : ($e instanceof ProviderException ? $e->httpStatus : null);
            $this->log($provider, $operation, $target, false, $e->getMessage(), $started, $cost, $status);
            if ($e instanceof ProviderException) {
                throw $e;
            }
            $retryable = $e instanceof ConnectionException || ($status !== null && ($status >= 500 || $status === 429));
            throw new ProviderException($this->friendlyMessage($e), $retryable, $status);
        }
    }

    protected function friendlyMessage(Throwable $e): string
    {
        if ($e instanceof ConnectionException) {
            return 'The data source could not be reached (timeout or connection error).';
        }
        if ($e instanceof RequestException) {
            return 'The data source returned HTTP '.$e->response?->status().'.';
        }

        return $e->getMessage();
    }

    public function usedToday(string $key): int
    {
        return ProviderLog::where('provider_key', $key)->where('created_at', '>=', now()->startOfDay())->count();
    }

    protected function log(DataProviderContract $provider, string $operation, ?string $target, bool $success, ?string $error, float $started, float $cost, ?int $status = null): void
    {
        $record = $this->record($provider->key());
        ProviderLog::create([
            'data_provider_id' => $record?->id,
            'provider_key' => $provider->key(),
            'operation' => $operation,
            'target' => $target ? mb_substr($target, 0, 500) : null,
            'success' => $success,
            'http_status' => $status,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'estimated_cost' => $cost,
            'error' => $error ? mb_substr($error, 0, 1000) : null,
        ]);
        if ($record) {
            $record->forceFill($success
                ? ['last_success_at' => now(), 'status' => $provider->isDemo() ? 'demo' : 'connected', 'status_message' => null]
                : ['last_failure_at' => now(), 'status_message' => $error ? mb_substr($error, 0, 500) : null])->save();
        }
    }

    public function record(string $key): ?DataProvider
    {
        if ($this->records === null) {
            $this->records = Schema::hasTable('data_providers') ? DataProvider::all()->keyBy('key')->all() : [];
        }

        return $this->records[$key] ?? null;
    }

    public function flushRecords(): void
    {
        $this->records = null;
    }

    /** Ensure every configured provider has a data_providers row and refresh its connection status. */
    public function sync(): void
    {
        foreach ($this->all() as $key => $provider) {
            $config = config('providers.providers.'.$key, []);
            $record = DataProvider::firstOrNew(['key' => $key]);
            if (! $record->exists) {
                $record->fill([
                    'is_enabled' => (bool) ($config['enabled'] ?? false),
                    'requests_per_minute' => $config['requests_per_minute'] ?? 30,
                    'daily_quota' => $config['daily_quota'] ?? null,
                    'cost_per_request' => $config['cost_per_request'] ?? 0,
                    'priority' => $config['priority'] ?? 100,
                ]);
            }
            $record->name = $provider->name();
            $record->capabilities = $provider->capabilities();
            $record->status = match (true) {
                ! ($config['enabled'] ?? false) => 'disabled',
                ! $provider->isConfigured() => 'not_configured',
                $provider->isDemo() => 'demo',
                $record->last_failure_at && (! $record->last_success_at || $record->last_failure_at->gt($record->last_success_at)) => 'error',
                default => 'connected',
            };
            if ($record->status === 'not_configured') {
                $record->status_message = $provider->configurationHint();
            }
            $record->save();
        }
        $this->flushRecords();
    }
}
