<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'size', 'color', 'condition', 'pack_quantity', 'unit', 'sku', 'gtin', 'signature'];

    protected $casts = ['pack_quantity' => 'decimal:2'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public static function makeSignature(?string $size, ?string $color, string $condition = 'new', $pack = 1): string
    {
        $norm = fn ($v) => trim(preg_replace('/[^a-z0-9.]+/', ' ', mb_strtolower((string) $v)));

        return hash('sha256', implode('|', [$norm($size), $norm($color), $norm($condition), (float) $pack]));
    }

    public function label(): string
    {
        return collect([$this->size, $this->color, $this->condition !== 'new' ? ucfirst($this->condition) : null])
            ->filter()->implode(' · ') ?: 'Standard';
    }
}
