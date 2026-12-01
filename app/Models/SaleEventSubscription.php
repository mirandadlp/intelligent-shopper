<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleEventSubscription extends Model
{
    protected $fillable = ['user_id', 'sale_event_id', 'retailer_id', 'category_id', 'notify_days_before'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function saleEvent(): BelongsTo
    {
        return $this->belongsTo(SaleEvent::class);
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
