<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    public const FREQUENCIES = [
        'hourly' => 60,
        'every_6_hours' => 360,
        'every_12_hours' => 720,
        'daily' => 1440,
        'weekly' => 10080,
        'manual' => null,
    ];

    protected $fillable = [
        'name', 'brand_id', 'category_id', 'model', 'sku', 'gtin', 'mpn', 'description', 'image_url', 'fingerprint',
        'reference_currency', 'lowest_price', 'reference_price', 'lowest_offer_retailer_id', 'lowest_recorded_price',
        'lowest_recorded_at', 'highest_recorded_price', 'availability', 'last_checked_at', 'last_price_change_at',
        'last_price_change_pct', 'next_check_at', 'monitoring_frequency', 'monitoring_status', 'consecutive_failures', 'is_demo',
    ];

    protected $casts = [
        'lowest_price' => 'decimal:2', 'reference_price' => 'decimal:2', 'lowest_recorded_price' => 'decimal:2',
        'highest_recorded_price' => 'decimal:2', 'last_price_change_pct' => 'decimal:2',
        'lowest_recorded_at' => 'datetime', 'last_checked_at' => 'datetime', 'last_price_change_at' => 'datetime',
        'next_check_at' => 'datetime', 'is_demo' => 'boolean',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function retailerProducts(): HasMany
    {
        return $this->hasMany(RetailerProduct::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(RetailerOffer::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class);
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    public function monitoringJobs(): HasMany
    {
        return $this->hasMany(MonitoringJob::class);
    }

    public function lowestOfferRetailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class, 'lowest_offer_retailer_id');
    }

    /** Build the deduplication fingerprint: GTIN wins, then brand+MPN, then normalized brand+name. */
    public static function makeFingerprint(?string $name, ?string $brand = null, ?string $gtin = null, ?string $mpn = null): string
    {
        $gtin = preg_replace('/\D/', '', (string) $gtin);
        if (strlen($gtin) >= 8) {
            return hash('sha256', 'gtin:'.ltrim($gtin, '0'));
        }
        $norm = fn ($v) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $v)));
        if ($mpn) {
            return hash('sha256', 'mpn:'.$norm($brand).'|'.$norm($mpn));
        }

        return hash('sha256', 'name:'.$norm($brand).'|'.$norm($name));
    }

    public static function frequencyMinutes(string $frequency): ?int
    {
        return array_key_exists($frequency, self::FREQUENCIES) ? self::FREQUENCIES[$frequency] : 1440;
    }
}
