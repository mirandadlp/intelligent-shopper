<?php

namespace App\Services\Deal;

use App\Models\CashbackOffer;
use App\Models\RetailerOffer;

/** Price breakdown for one offer, from the point of view of one user. All amounts in $currency. */
final class OfferEvaluation
{
    public function __construct(
        public RetailerOffer $offer,
        public string $currency,
        public float $unitPrice,
        public int $quantity,
        public float $subtotal,
        public float $promoDiscount,
        /** @var array<int, array{id: int, code: string, amount: float, notes: array}> */
        public array $appliedCodes,
        /** @var array<int, array{id: int, code: string, reasons: array}> */
        public array $ineligibleCodes,
        public ?float $shipping,
        public float $taxRate,
        public float $tax,
        public float $checkoutPrice,
        public float $cashbackAmount,
        public ?CashbackOffer $cashbackOffer,
        public array $cashbackNotes,
        public float $effectivePrice,
        public ?float $referencePrice,
        public bool $purchasable,
        public bool $fresh,
        public float $exchangeRate = 1.0,
        /** @var array<int, string> */
        public array $notes = [],
    ) {
    }

    public function discountPct(): ?float
    {
        $ref = $this->referencePrice;
        if (! $ref || $ref <= 0) {
            return null;
        }
        $pct = ($ref - $this->unitPrice) / $ref * 100;

        return $pct > 0 ? round($pct, 1) : 0.0;
    }

    public function toArray(): array
    {
        $o = $this->offer;

        return [
            'offer_id' => $o->id,
            'retailer' => $o->retailer ? ['id' => $o->retailer->id, 'name' => $o->retailer->name, 'domain' => $o->retailer->domain,
                'is_authorized' => $o->retailer->is_authorized, 'is_demo' => $o->retailer->is_demo] : null,
            'url' => $o->retailerProduct?->url,
            'variant_label' => $o->variant_label,
            'condition' => $o->condition,
            'currency' => $this->currency,
            'unit_price' => $this->unitPrice,
            'original_price' => $o->original_price !== null ? round((float) $o->original_price * $this->exchangeRate, 2) : null,
            'reference_price' => $this->referencePrice,
            'discount_pct' => $this->discountPct(),
            'quantity' => $this->quantity,
            'subtotal' => $this->subtotal,
            'promo_discount' => $this->promoDiscount,
            'applied_codes' => $this->appliedCodes,
            'ineligible_codes' => $this->ineligibleCodes,
            'shipping' => $this->shipping,
            'tax_rate' => $this->taxRate,
            'tax' => $this->tax,
            'checkout_price' => $this->checkoutPrice,
            'cashback_amount' => $this->cashbackAmount,
            'cashback' => $this->cashbackOffer ? [
                'id' => $this->cashbackOffer->id,
                'provider' => $this->cashbackOffer->provider?->name,
                'rate' => $this->cashbackOffer->describeRate(),
            ] : null,
            'cashback_notes' => $this->cashbackNotes,
            'effective_price' => $this->effectivePrice,
            'availability' => $o->availability,
            'is_online' => $o->is_online,
            'is_in_store' => $o->is_in_store,
            'pickup_available' => $o->pickup_available,
            'expires_at' => $o->expires_at?->toIso8601String(),
            'last_verified_at' => $o->last_verified_at?->toIso8601String(),
            'verification_status' => $o->verification_status,
            'purchasable' => $this->purchasable,
            'fresh' => $this->fresh,
            'is_demo' => $o->is_demo,
            'tags' => $o->tags ?? [],
            'exchange_rate' => $this->exchangeRate,
            'notes' => $this->notes,
        ];
    }
}
