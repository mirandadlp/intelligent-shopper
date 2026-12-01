<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([CategorySeeder::class, CashbackProviderSeeder::class, SaleEventSeeder::class]);
        app(ProviderRegistry::class)->sync();
        Artisan::call('currency:refresh');

        // Local accounts (change these passwords outside local development)
        User::updateOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Administrator', 'password' => 'password', 'role' => 'admin', 'email_verified_at' => now(),
        ]);
        User::updateOrCreate(['email' => 'demo@example.com'], [
            'name' => 'Demo Shopper', 'password' => 'password', 'role' => 'user', 'email_verified_at' => now(),
        ]);

        if (config('providers.demo_data_enabled')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
