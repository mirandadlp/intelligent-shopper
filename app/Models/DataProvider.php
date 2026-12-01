<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataProvider extends Model
{
    protected $fillable = ['key', 'name', 'capabilities', 'is_enabled', 'status', 'status_message', 'requests_per_minute',
        'daily_quota', 'cost_per_request', 'priority', 'last_success_at', 'last_failure_at'];

    protected $casts = ['capabilities' => 'array', 'is_enabled' => 'boolean', 'cost_per_request' => 'float',
        'last_success_at' => 'datetime', 'last_failure_at' => 'datetime'];

    public function logs(): HasMany
    {
        return $this->hasMany(ProviderLog::class);
    }
}
