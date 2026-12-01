<?php

namespace App\Services\Providers\Data;

/** A product found by a discovery / URL lookup provider, before it is saved. */
final class ProductCandidate
{
    public function __construct(
        public string $providerKey,
        public string $name,
        public ?string $brand = null,
        public ?string $description = null,
        public ?string $imageUrl = null,
        public ?float $price = null,
        public ?float $originalPrice = null,
        public string $currency = 'USD',
        public ?string $retailerName = null,
        public ?string $retailerDomain = null,
        public ?string $url = null,
        public ?string $externalId = null,
        public ?string $gtin = null,
        public ?string $mpn = null,
        public ?string $sku = null,
        public string $availability = 'unknown',
        public string $condition = 'new',
        public ?string $category = null,
        public ?float $shippingCost = null,
        /** @var array<int, array{size?: ?string, color?: ?string, sku?: ?string, gtin?: ?string, price?: ?float, availability?: ?string}> */
        public array $variants = [],
        public bool $isDemo = false,
    ) {
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $data): self
    {
        $allowed = array_intersect_key($data, get_class_vars(self::class));

        return new self(...$allowed);
    }

    public function discountPct(): ?float
    {
        if (! $this->price || ! $this->originalPrice || $this->originalPrice <= $this->price) {
            return null;
        }

        return round(($this->originalPrice - $this->price) / $this->originalPrice * 100, 1);
    }
}
