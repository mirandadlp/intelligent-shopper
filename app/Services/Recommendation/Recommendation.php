<?php

namespace App\Services\Recommendation;

final class Recommendation
{
    public const LABELS = [
        'buy_now' => 'Buy now',
        'consider_purchasing' => 'Consider purchasing',
        'wait' => 'Wait for a better price',
        'target_reached' => 'Target price reached',
        'monitor_upcoming_sales' => 'Monitor upcoming sales',
        'insufficient_data' => 'Insufficient data',
    ];

    /** @param array<int, string> $reasons */
    public function __construct(public string $code, public array $reasons)
    {
    }

    public function label(): string
    {
        return self::LABELS[$this->code];
    }

    public function explanation(): string
    {
        return implode(' ', $this->reasons);
    }

    public function toArray(): array
    {
        return ['code' => $this->code, 'label' => $this->label(), 'reasons' => $this->reasons, 'explanation' => $this->explanation()];
    }
}
