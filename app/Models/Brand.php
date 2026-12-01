<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Brand extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'website'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public static function findOrCreateByName(?string $name): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return static::firstOrCreate(['slug' => Str::slug($name)], ['name' => Str::limit($name, 150, '')]);
    }
}
