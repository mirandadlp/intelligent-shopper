<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared validation for user preferences on a wishlist item (create + update). */
class WishlistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public static function preferenceRules(int $userId): array
    {
        return [
            'wishlist_id' => ['nullable', 'integer', Rule::exists('wishlists', 'id')->where('user_id', $userId)],
            'preferred_size' => ['nullable', 'string', 'max:60'],
            'preferred_color' => ['nullable', 'string', 'max:60'],
            'preferred_condition' => ['nullable', Rule::in(['new', 'refurbished', 'used', 'any'])],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'known_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'target_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'currency' => ['nullable', 'string', 'size:3', Rule::in(config('currency.supported'))],
            'desired_purchase_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_retailer_ids' => ['nullable', 'array', 'max:30'],
            'preferred_retailer_ids.*' => ['integer', 'exists:retailers,id'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'monitoring_frequency' => ['nullable', Rule::in(array_keys(Product::FREQUENCIES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function rules(): array
    {
        return self::preferenceRules((int) $this->user()->id);
    }
}
