<?php

namespace App\Providers;

use App\Services\Currency\CurrencyConverter;
use App\Services\Providers\ProviderRegistry;
use App\Services\Security\UrlGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class);
        $this->app->singleton(CurrencyConverter::class);
        $this->app->singleton(UrlGuard::class, fn () => new UrlGuard((array) config('security.url_guard', [])));
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Gate::define('admin', fn ($user) => $user->isAdmin());

        // Outbound lookups are expensive and hit third parties — keep them tight per user.
        RateLimiter::for('lookups', fn (Request $request) => [
            Limit::perMinute(15)->by('lookup:'.$request->user()?->id ?: $request->ip()),
            Limit::perDay(300)->by('lookup-day:'.$request->user()?->id ?: $request->ip()),
        ]);
        RateLimiter::for('refresh', fn (Request $request) => Limit::perMinute(6)->by('refresh:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('mutations', fn (Request $request) => Limit::perMinute(120)->by('mut:'.($request->user()?->id ?: $request->ip())));
    }
}
