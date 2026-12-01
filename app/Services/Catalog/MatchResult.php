<?php

namespace App\Services\Catalog;

final class MatchResult
{
    public function __construct(public string $status, public float $confidence, public array $notes = [])
    {
    }

    public function isMatch(): bool
    {
        return $this->status === 'matched';
    }
}
