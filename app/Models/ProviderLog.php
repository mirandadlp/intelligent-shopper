<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['data_provider_id', 'provider_key', 'operation', 'target', 'success', 'http_status',
        'duration_ms', 'estimated_cost', 'error'];

    protected $casts = ['success' => 'boolean', 'estimated_cost' => 'float', 'created_at' => 'datetime'];

    public function dataProvider(): BelongsTo
    {
        return $this->belongsTo(DataProvider::class);
    }
}
