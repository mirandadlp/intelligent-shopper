<?php

namespace Database\Seeders;

use App\Models\CashbackProvider;
use Illuminate\Database\Seeder;

/**
 * Known cashback / rewards programmes. None of them offers a public API, so their
 * integration_status is "not_configured"; offers are admin-managed until a partnership exists.
 */
class CashbackProviderSeeder extends Seeder
{
    public function run(): void
    {
        $providers = [
            ['name' => 'Rakuten', 'slug' => 'rakuten', 'type' => 'portal', 'website' => 'https://www.rakuten.com', 'payout_terms' => 'Paid quarterly via check or PayPal after a minimum balance.'],
            ['name' => 'TopCashback', 'slug' => 'topcashback', 'type' => 'portal', 'website' => 'https://www.topcashback.com', 'payout_terms' => 'Payable once confirmed by the retailer, typically 30–90 days.'],
            ['name' => 'Capital One Shopping', 'slug' => 'capital-one-shopping', 'type' => 'portal', 'website' => 'https://capitaloneshopping.com', 'payout_terms' => 'Rewards redeemable for gift cards.'],
            ['name' => 'Retailer loyalty programme', 'slug' => 'retailer-loyalty', 'type' => 'loyalty', 'website' => null, 'payout_terms' => 'Points or rewards issued by the retailer; terms vary.'],
        ];
        foreach ($providers as $p) {
            CashbackProvider::updateOrCreate(['slug' => $p['slug']], $p + ['integration_status' => 'not_configured']);
        }
    }
}
