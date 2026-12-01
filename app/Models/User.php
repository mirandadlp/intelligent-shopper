<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    /** Preferences, created with defaults on first access. */
    public function preferences(): UserPreference
    {
        return $this->preference ?? tap($this->preference()->create([]), fn ($p) => $this->setRelation('preference', $p->fresh()));
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class)->orderBy('sort_order')->orderBy('name');
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function savedFilters(): HasMany
    {
        return $this->hasMany(SavedFilter::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function priceAlerts(): HasMany
    {
        return $this->hasMany(PriceAlert::class);
    }

    public function retailerPreferences(): BelongsToMany
    {
        return $this->belongsToMany(Retailer::class, 'user_retailer_preferences')->withPivot('preference')->withTimestamps();
    }

    public function preferredRetailerIds(): array
    {
        return $this->retailerPreferences()->wherePivot('preference', 'preferred')->pluck('retailers.id')->all();
    }

    public function excludedRetailerIds(): array
    {
        return $this->retailerPreferences()->wherePivot('preference', 'excluded')->pluck('retailers.id')->all();
    }
}
