<?php

namespace App\Services\Filters;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/** Normalized, validated access to filter query parameters. */
final class FilterInput
{
    public function __construct(public array $values)
    {
    }

    public static function from(array $input): self
    {
        return new self(array_filter($input, fn ($v) => $v !== null && $v !== '' && $v !== []));
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function num(string $key): ?float
    {
        $v = $this->values[$key] ?? null;

        return is_numeric($v) ? (float) $v : null;
    }

    public function int(string $key): ?int
    {
        $v = $this->values[$key] ?? null;

        return is_numeric($v) ? (int) $v : null;
    }

    public function bool(string $key): bool
    {
        return filter_var($this->values[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function str(string $key, int $max = 120): ?string
    {
        $v = $this->values[$key] ?? null;

        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : null;
    }

    /** @return array<int, string> */
    public function list(string $key): array
    {
        $v = $this->values[$key] ?? [];
        if (is_string($v)) {
            $v = explode(',', $v);
        }

        return array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : null, Arr::wrap($v))));
    }

    /** @return array<int, int> */
    public function ids(string $key): array
    {
        return array_values(array_unique(array_map('intval', array_filter($this->list($key), 'is_numeric'))));
    }

    public function date(string $key): ?Carbon
    {
        $v = $this->str($key, 30);
        if (! $v) {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    public function oneOf(string $key, array $allowed, ?string $default = null): ?string
    {
        $v = $this->str($key);

        return in_array($v, $allowed, true) ? $v : $default;
    }
}
