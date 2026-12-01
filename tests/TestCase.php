<?php

namespace Tests;

use App\Services\Security\UrlGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.testing.ensure_pages_exist' => false]);
        Http::preventStrayRequests();
    }

    /** Make every hostname resolve to a public IP (no real DNS). */
    protected function fakePublicDns(string $ip = '93.184.216.34'): void
    {
        app(UrlGuard::class)->setResolver(fn ($h) => [$ip]);
    }
}
