<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWishlistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $manual = fn () => $this->input('method') === 'manual';

        return array_merge(WishlistItemRequest::preferenceRules((int) $this->user()->id), [
            'method' => ['required', Rule::in(['search', 'url', 'manual'])],
            // Search / URL: the server-side cached candidate token returned by /lookup/*
            'candidate_token' => [Rule::requiredIf(! $manual()), 'nullable', 'string', 'size:40'],
            // Manual entry
            'name' => [Rule::requiredIf($manual), 'nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:150'],
            'model' => ['nullable', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:120'],
            'gtin' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\- ]+$/'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'product_url' => ['nullable', 'url:http,https', 'max:2000'],
        ]);
    }
}
