<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetailerLocation extends Model
{
    use HasFactory;

    protected $fillable = ['retailer_id', 'name', 'address_line', 'city', 'region', 'postal_code', 'country_code',
        'latitude', 'longitude', 'offers_pickup', 'offers_same_day', 'external_id'];

    protected $casts = ['offers_pickup' => 'boolean', 'offers_same_day' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }
}
