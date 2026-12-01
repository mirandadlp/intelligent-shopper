<?php

namespace App\Services\Providers\Demo;

/**
 * Fictional catalog used for demonstrations and local testing. Brands, retailers and prices
 * are invented (retailer domains use the reserved .test TLD) so they cannot be mistaken for
 * real offers.
 */
class DemoCatalog
{
    public const RETAILERS = [
        'northwind-home.test' => ['name' => 'Northwind Home (Demo)', 'free_shipping_threshold' => 75, 'shipping' => 6.95, 'in_store' => true],
        'meridian-beauty.test' => ['name' => 'Meridian Beauty (Demo)', 'free_shipping_threshold' => 50, 'shipping' => 5.00, 'in_store' => true],
        'harbor-outfitters.test' => ['name' => 'Harbor Outfitters (Demo)', 'free_shipping_threshold' => 100, 'shipping' => 8.00, 'in_store' => false],
        'voltline-electronics.test' => ['name' => 'Voltline Electronics (Demo)', 'free_shipping_threshold' => 35, 'shipping' => 4.99, 'in_store' => true],
        'atlas-marketplace.test' => ['name' => 'Atlas Marketplace (Demo)', 'free_shipping_threshold' => null, 'shipping' => 3.99, 'in_store' => false, 'marketplace' => true],
    ];

    public static function items(): array
    {
        return [
            [
                'slug' => 'sandalwood-classic-candle', 'name' => 'Sandalwood No. 9 Classic Candle 8.5 oz', 'brand' => 'Atelier Lumen',
                'category' => 'candles-and-home-fragrance', 'gtin' => '0000000000017',
                'description' => 'Hand-poured soy blend candle with notes of sandalwood, cardamom and cedar. Approx. 60-hour burn.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Northwind Home (Demo)', 'domain' => 'northwind-home.test', 'price' => 78.00, 'original' => 82.00, 'shipping' => null],
                    ['retailer' => 'Meridian Beauty (Demo)', 'domain' => 'meridian-beauty.test', 'price' => 82.00],
                    ['retailer' => 'Atlas Marketplace (Demo)', 'domain' => 'atlas-marketplace.test', 'price' => 71.50, 'original' => 82.00, 'shipping' => 3.99],
                ],
            ],
            [
                'slug' => 'aurora-noise-cancelling-headphones', 'name' => 'Aurora ANC 700 Wireless Headphones', 'brand' => 'Sonique',
                'category' => 'electronics', 'gtin' => '0000000000024',
                'description' => 'Over-ear wireless headphones with adaptive noise cancelling and 30-hour battery life.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Voltline Electronics (Demo)', 'domain' => 'voltline-electronics.test', 'price' => 279.99, 'original' => 349.99],
                    ['retailer' => 'Atlas Marketplace (Demo)', 'domain' => 'atlas-marketplace.test', 'price' => 289.00, 'original' => 349.99],
                    ['retailer' => 'Harbor Outfitters (Demo)', 'domain' => 'harbor-outfitters.test', 'price' => 349.99],
                ],
            ],
            [
                'slug' => 'hydra-renewal-serum', 'name' => 'Hydra Renewal Serum 30 ml', 'brand' => 'Maison Verre',
                'category' => 'beauty-and-skincare', 'gtin' => '0000000000031',
                'description' => 'Lightweight hyaluronic serum for daily hydration.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Meridian Beauty (Demo)', 'domain' => 'meridian-beauty.test', 'price' => 64.00, 'original' => 68.00],
                    ['retailer' => 'Northwind Home (Demo)', 'domain' => 'northwind-home.test', 'price' => 68.00],
                ],
            ],
            [
                'slug' => 'trail-runner-gtx', 'name' => 'Trail Runner GTX Shoe', 'brand' => 'Ridgeway',
                'category' => 'shoes', 'gtin' => '0000000000048',
                'description' => 'Waterproof trail running shoe with a grippy lugged outsole.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Harbor Outfitters (Demo)', 'domain' => 'harbor-outfitters.test', 'price' => 119.95, 'original' => 159.95],
                    ['retailer' => 'Atlas Marketplace (Demo)', 'domain' => 'atlas-marketplace.test', 'price' => 134.00, 'original' => 159.95],
                ],
            ],
            [
                'slug' => 'linen-duvet-set-queen', 'name' => 'Stonewashed Linen Duvet Set — Queen', 'brand' => 'Casa Fen',
                'category' => 'home-and-living', 'gtin' => '0000000000055',
                'description' => 'European flax linen duvet cover with two shams.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Northwind Home (Demo)', 'domain' => 'northwind-home.test', 'price' => 229.00, 'original' => 289.00],
                    ['retailer' => 'Atlas Marketplace (Demo)', 'domain' => 'atlas-marketplace.test', 'price' => 245.00],
                ],
            ],
            [
                'slug' => 'smartwatch-pulse-2', 'name' => 'Pulse 2 Smartwatch 41 mm', 'brand' => 'Kinetic',
                'category' => 'smartphones-and-wearables', 'gtin' => '0000000000062',
                'description' => 'Fitness-focused smartwatch with GPS and heart-rate monitoring.',
                'image' => null,
                'offers' => [
                    ['retailer' => 'Voltline Electronics (Demo)', 'domain' => 'voltline-electronics.test', 'price' => 199.00, 'original' => 249.00],
                    ['retailer' => 'Atlas Marketplace (Demo)', 'domain' => 'atlas-marketplace.test', 'price' => 189.00, 'original' => 249.00, 'availability' => 'low_stock'],
                ],
            ],
        ];
    }
}
