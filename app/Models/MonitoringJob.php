<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringJob extends Model
{
    protected $fillable = ['product_id', 'trigger', 'status', 'attempts', 'offers_checked', 'offers_updated',
        'observations_recorded', 'notifications_created', 'error', 'details', 'started_at', 'finished_at'];

    protected $casts = ['details' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
