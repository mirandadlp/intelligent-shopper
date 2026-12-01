<?php

namespace App\Services\Deal;

final class EligibilityResult
{
    /** @param array<int, string> $reasons */
    public function __construct(
        public bool $eligible,
        public float $amount = 0.0,
        public array $reasons = [],
        public array $notes = [],
    ) {
    }

    public static function no(string ...$reasons): self
    {
        return new self(false, 0.0, $reasons);
    }
}
