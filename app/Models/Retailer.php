<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Retailer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'domain', 'logo_url', 'country_code', 'currency', 'is_authorized', 'is_marketplace',
        'has_online', 'has_in_store', 'offers_pickup', 'offers_same_day', 'ships_internationally', 'ships_to',
        'free_shipping_threshold', 'standard_shipping_cost', 'loyalty_program', 'affiliate_network', 'is_active', 'is_demo',
    ];

    protected $casts = [
        'is_authorized' => 'boolean', 'is_marketplace' => 'boolean', 'has_online' => 'boolean',
        'has_in_store' => 'boolean', 'offers_pickup' => 'boolean', 'offers_same_day' => 'boolean',
        'ships_internationally' => 'boolean', 'ships_to' => 'array', 'is_active' => 'boolean', 'is_demo' => 'boolean',
        'free_shipping_threshold' => 'decimal:2', 'standard_shipping_cost' => 'decimal:2',
    ];

    public function locations(): HasMany
    {
        return $this->hasMany(RetailerLocation::class);
    }

    public function retailerProducts(): HasMany
    {
        return $this->hasMany(RetailerProduct::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(RetailerOffer::class);
    }

    public function promotionalCodes(): HasMany
    {
        return $this->hasMany(PromotionalCode::class);
    }

    public function cashbackOffers(): HasMany
    {
        return $this->hasMany(CashbackOffer::class);
    }

    public function shipsTo(?string $countryCode): bool
    {
        if (! $countryCode) {
            return true;
        }
        $countryCode = strtoupper($countryCode);
        if ($countryCode === $this->country_code) {
            return true;
        }
        $list = $this->ships_to ?? [];

        return in_array($countryCode, $list, true) || ($this->ships_internationally && empty($list));
    }

    /** Find or create a retailer from a host name (e.g. www.example.com). */
    public static function findOrCreateByDomain(string $host, ?string $name = null, array $attributes = []): self
    {
        $domain = strtolower(preg_replace('/^www\./i', '', $host));

        return static::firstOrCreate(['domain' => $domain], array_merge([
            'name' => $name ?: Str::headline(explode('.', $domain)[0]),
            'slug' => Str::slug($domain),
        ], $attributes));
    }
}
