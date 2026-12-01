<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $fillable = ['user_id', 'currency', 'country_code', 'region', 'city', 'postal_code', 'latitude', 'longitude',
        'tax_rate_override', 'memberships', 'first_time_customer_at', 'default_monitoring_frequency', 'theme', 'wishlist_view',
        'notification_mode', 'notify_in_app', 'notify_email', 'min_price_drop_pct', 'quiet_hours_start', 'quiet_hours_end',
        'timezone', 'notification_types', 'last_digest_sent_at'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'tax_rate_override' => 'float', 'memberships' => 'array',
        'first_time_customer_at' => 'array', 'notify_in_app' => 'boolean', 'notify_email' => 'boolean',
        'min_price_drop_pct' => 'float', 'notification_types' => 'array', 'last_digest_sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wantsType(string $type): bool
    {
        return $this->notification_types === null || in_array($type, $this->notification_types, true);
    }
}
