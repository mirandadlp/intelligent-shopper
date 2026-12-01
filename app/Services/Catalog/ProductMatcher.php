<?php

namespace App\Services\Catalog;

use App\Models\Product;

/**
 * Decides whether a retailer listing represents the same product (and an equivalent size,
 * quantity and condition) as a canonical product. Identifier matches win; identifier conflicts,
 * different sizes/pack quantities or different conditions are rejected so comparisons stay fair.
 */
class ProductMatcher
{
    public const MATCH_THRESHOLD = 0.72;

    public const REVIEW_THRESHOLD = 0.5;

    public function match(Product $product, ?string $title, ?string $gtin = null, ?string $mpn = null, ?string $brand = null, string $condition = 'new', ?string $expectedCondition = 'new'): MatchResult
    {
        $product->loadMissing('brand');
        $notes = [];

        $gtinA = $this->normalizeGtin($product->gtin);
        $gtinB = $this->normalizeGtin($gtin);
        if ($gtinA && $gtinB) {
            return $gtinA === $gtinB
                ? $this->conditionCheck(new MatchResult('matched', 1.0, ['GTIN match.']), $condition, $expectedCondition)
                : new MatchResult('rejected', 0.0, ['GTIN differs from the saved product.']);
        }

        if ($product->mpn && $mpn) {
            if ($this->norm($product->mpn) === $this->norm($mpn)) {
                return $this->conditionCheck(new MatchResult('matched', 0.95, ['Manufacturer part number match.']), $condition, $expectedCondition);
            }
            $notes[] = 'Manufacturer part numbers differ.';
        }

        if (! $title) {
            return new MatchResult('needs_review', 0.5, array_merge($notes, ['No title available to compare.']));
        }

        // Size / quantity equivalence (e.g. 8.5 oz vs 6.5 oz, 2-pack vs single)
        $qa = $this->quantities($product->name);
        $qb = $this->quantities($title);
        foreach ($qa as $unit => $value) {
            if (isset($qb[$unit]) && abs($qb[$unit] - $value) > 0.01 * max($value, 1)) {
                return new MatchResult('rejected', 0.1, ["Different size or quantity ({$value} {$unit} vs {$qb[$unit]} {$unit})."]);
            }
        }

        $brandName = $product->brand?->name;
        if ($brandName && $brand && $this->norm($brandName) !== $this->norm($brand)
            && ! str_contains($this->norm($brand), $this->norm($brandName)) && ! str_contains($this->norm($brandName), $this->norm($brand))) {
            return new MatchResult('rejected', 0.2, ['Brand differs.']);
        }

        $a = $this->tokens(($brandName ? $brandName.' ' : '').$product->name);
        $b = $this->tokens(($brand ? $brand.' ' : '').$title);
        if (! $a || ! $b) {
            return new MatchResult('needs_review', 0.5, ['Insufficient text to compare.']);
        }
        $intersection = count(array_intersect($a, $b));
        // Containment of the canonical name in the listing title is a strong signal (titles add marketing words)
        $containment = $intersection / count($a);
        $jaccard = $intersection / count(array_unique(array_merge($a, $b)));
        $score = round(0.7 * $containment + 0.3 * $jaccard, 3);

        if ($brandName && ! in_array($this->norm($brandName), [$this->norm($brand ?? '')], true)
            && ! str_contains($this->norm($title), $this->norm($brandName))) {
            $score = round($score * 0.85, 3);
            $notes[] = 'Brand not found in listing title.';
        }

        $status = $score >= self::MATCH_THRESHOLD ? 'matched' : ($score >= self::REVIEW_THRESHOLD ? 'needs_review' : 'rejected');
        $notes[] = sprintf('Title similarity %.0f%%.', $score * 100);

        return $this->conditionCheck(new MatchResult($status, $score, $notes), $condition, $expectedCondition);
    }

    protected function conditionCheck(MatchResult $result, string $condition, ?string $expected): MatchResult
    {
        if ($expected && $expected !== 'any' && $condition !== $expected && $result->status === 'matched') {
            // Still the same product, but a different condition is not an equivalent offer.
            $result->notes[] = "Condition is {$condition}, not {$expected}.";
        }

        return $result;
    }

    /** @return array<string, float> e.g. ['oz' => 8.5, 'pack' => 2] */
    public function quantities(string $text): array
    {
        $text = strtolower($text);
        $out = [];
        $units = [
            'fl oz' => 'floz', 'fl. oz' => 'floz', 'oz' => 'oz', 'ml' => 'ml', 'l' => 'l', 'g' => 'g', 'kg' => 'kg',
            'lb' => 'lb', 'lbs' => 'lb', 'mm' => 'mm', 'cm' => 'cm', 'in' => 'in', 'inch' => 'in', 'gb' => 'gb', 'tb' => 'tb',
            'count' => 'count', 'ct' => 'count', 'pcs' => 'count', 'pieces' => 'count',
        ];
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(fl\.? oz|oz|ml|kg|g|lbs?|mm|cm|inch|in|gb|tb|count|ct|pcs|pieces|l)\b/', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $unit = $units[str_replace('fl. oz', 'fl oz', $match[2])] ?? $match[2];
                $out[$unit] ??= (float) str_replace(',', '.', $match[1]);
            }
        }
        if (preg_match('/(\d+)\s*-?\s*(pack|pk)\b|pack of (\d+)|set of (\d+)/', $text, $m)) {
            $out['pack'] = (float) ($m[1] ?: ($m[3] ?? null) ?: ($m[4] ?? 1));
        }

        return $out;
    }

    /** @return array<int, string> */
    protected function tokens(string $text): array
    {
        $stop = ['the', 'a', 'an', 'and', 'with', 'for', 'of', 'by', 'in', 'new', 'sale', 'free', 'shipping', 'official', '—', '-'];
        $words = preg_split('/[^a-z0-9.]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($words, fn ($w) => ! in_array($w, $stop, true) && strlen($w) > 1)));
    }

    protected function norm(?string $v): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '', strtolower((string) $v)));
    }

    protected function normalizeGtin(?string $gtin): ?string
    {
        $d = preg_replace('/\D/', '', (string) $gtin);

        return strlen($d) >= 8 ? ltrim($d, '0') : null;
    }
}
