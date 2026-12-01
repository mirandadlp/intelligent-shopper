<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashbackProvider extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'type', 'website', 'integration_status', 'payout_terms', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function offers(): HasMany
    {
        return $this->hasMany(CashbackOffer::class);
    }
}
