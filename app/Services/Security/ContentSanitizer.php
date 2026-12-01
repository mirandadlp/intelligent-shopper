<?php

namespace App\Services\Security;

use Illuminate\Support\Str;

/** Sanitizes text and URLs imported from retailer pages and third-party APIs. */
class ContentSanitizer
{
    public static function text(?string $value, int $limit = 255): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $value);
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        return $value === '' ? null : (mb_strlen($value) > $limit ? mb_substr($value, 0, $limit - 1).'…' : $value);
    }

    public static function url(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 1000 || ! preg_match('#^https?://#i', $value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }

    public static function money($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            $n = (float) $value;
        } else {
            $s = preg_replace('/[^\d.,]/', '', (string) $value);
            // "1.234,56" (EU) vs "1,234.56" (US)
            if (preg_match('/,\d{2}$/', $s) && str_contains($s, '.')) {
                $s = str_replace(['.', ','], ['', '.'], $s);
            } elseif (preg_match('/,\d{2}$/', $s)) {
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
            if ($s === '' || ! is_numeric($s)) {
                return null;
            }
            $n = (float) $s;
        }

        return ($n >= 0 && $n < 10_000_000) ? round($n, 2) : null;
    }

    public static function currency(?string $value, string $default = 'USD'): string
    {
        $value = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{3}$/', $value) ? $value : $default;
    }
}
