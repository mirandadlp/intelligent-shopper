<?php

namespace App\Services\Providers\StructuredData;

use App\Services\Providers\AbstractProvider;
use App\Services\Security\ContentSanitizer;
use DOMDocument;
use DOMXPath;

/**
 * Extracts product data published by retailers as schema.org JSON-LD, microdata-style meta tags,
 * or OpenGraph product tags. Only data that is explicitly present on the page is returned.
 */
class StructuredDataParser
{
    /** @return array<string, mixed>|null */
    public function parse(string $html, string $url): ?array
    {
        if (trim($html) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $product = $this->fromJsonLd($xpath);
        $meta = $this->fromMeta($xpath);

        if (! $product && ! ($meta['name'] ?? null)) {
            return null;
        }

        $data = array_merge(array_filter($meta, fn ($v) => $v !== null && $v !== []), array_filter($product ?? [], fn ($v) => $v !== null && $v !== []));
        $data['source'] = $product ? 'json-ld' : 'opengraph';
        if (! empty($data['image']) && ! preg_match('#^https?://#', $data['image'])) {
            $data['image'] = $this->absolutize($data['image'], $url);
        }

        return $data;
    }

    protected function fromJsonLd(DOMXPath $xpath): ?array
    {
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $node) {
            $json = json_decode(trim($node->textContent), true);
            if (! is_array($json)) {
                continue;
            }
            $found = $this->findProductNode($json);
            if ($found) {
                return $this->mapProduct($found);
            }
        }

        return null;
    }

    protected function findProductNode(array $node): ?array
    {
        $type = $node['@type'] ?? null;
        $types = is_array($type) ? $type : [$type];
        if (array_intersect(['Product', 'ProductGroup', 'IndividualProduct', 'ProductModel'], $types)) {
            return $node;
        }
        foreach (['@graph', 'mainEntity', 'itemListElement'] as $key) {
            if (isset($node[$key]) && is_array($node[$key])) {
                $found = $this->findProductNode(array_is_list($node[$key]) ? ['@graph' => $node[$key]] : $node[$key]);
                if ($found) {
                    return $found;
                }
            }
        }
        if (array_is_list($node)) {
            foreach ($node as $child) {
                if (is_array($child) && ($found = $this->findProductNode($child))) {
                    return $found;
                }
            }
        }
        if (isset($node['@graph']) && is_array($node['@graph'])) {
            foreach ($node['@graph'] as $child) {
                if (is_array($child) && ($found = $this->findProductNode($child))) {
                    return $found;
                }
            }
        }

        return null;
    }

    protected function mapProduct(array $p): array
    {
        $variants = [];
        $offerSource = $p['offers'] ?? null;

        // ProductGroup with variants
        if (! empty($p['hasVariant']) && is_array($p['hasVariant'])) {
            foreach (array_is_list($p['hasVariant']) ? $p['hasVariant'] : [$p['hasVariant']] as $variant) {
                if (! is_array($variant)) {
                    continue;
                }
                $vOffer = $this->firstOffer($variant['offers'] ?? null);
                $variants[] = array_filter([
                    'name' => ContentSanitizer::text($variant['name'] ?? null),
                    'size' => ContentSanitizer::text($this->scalar($variant['size'] ?? null), 60),
                    'color' => ContentSanitizer::text($this->scalar($variant['color'] ?? null), 60),
                    'sku' => ContentSanitizer::text($variant['sku'] ?? null, 120),
                    'gtin' => $this->gtin($variant),
                    'price' => ContentSanitizer::money($vOffer['price'] ?? $vOffer['lowPrice'] ?? null),
                    'availability' => AbstractProvider::normalizeAvailability($vOffer['availability'] ?? null),
                ], fn ($v) => $v !== null);
                $offerSource ??= $variant['offers'] ?? null;
            }
        }

        $offer = $this->firstOffer($offerSource);
        $price = ContentSanitizer::money($offer['price'] ?? $offer['lowPrice'] ?? ($offer['priceSpecification']['price'] ?? null));
        $original = null;
        foreach ((array) ($offer['priceSpecification'] ?? []) as $spec) {
            if (is_array($spec) && str_contains(strtolower((string) ($spec['priceType'] ?? '')), 'listprice')) {
                $original = ContentSanitizer::money($spec['price'] ?? null);
            }
        }
        $original ??= ContentSanitizer::money($offer['highPrice'] ?? null);
        if ($original !== null && $price !== null && $original <= $price) {
            $original = null;
        }

        $shipping = null;
        if (isset($offer['shippingDetails']['shippingRate']['value'])) {
            $shipping = ContentSanitizer::money($offer['shippingDetails']['shippingRate']['value']);
        }

        $brand = $p['brand'] ?? null;
        if (is_array($brand)) {
            $brand = $brand['name'] ?? ($brand[0]['name'] ?? null);
        }

        $image = $p['image'] ?? null;
        if (is_array($image)) {
            $image = $image['url'] ?? ($image[0]['url'] ?? ($image[0] ?? null));
        }

        $seller = $offer['seller']['name'] ?? null;

        return [
            'name' => ContentSanitizer::text($p['name'] ?? null),
            'brand' => ContentSanitizer::text(is_string($brand) ? $brand : null, 150),
            'description' => ContentSanitizer::text($p['description'] ?? null, 2000),
            'image' => is_string($image) ? $image : null,
            'price' => $price,
            'original_price' => $original,
            'currency' => ContentSanitizer::currency($offer['priceCurrency'] ?? ($offer['priceSpecification']['priceCurrency'] ?? null), 'USD'),
            'availability' => AbstractProvider::normalizeAvailability($offer['availability'] ?? null),
            'condition' => AbstractProvider::normalizeCondition($offer['itemCondition'] ?? ($p['itemCondition'] ?? null)),
            'sku' => ContentSanitizer::text($this->scalar($p['sku'] ?? null), 120),
            'mpn' => ContentSanitizer::text($this->scalar($p['mpn'] ?? null), 120),
            'gtin' => $this->gtin($p),
            'category' => ContentSanitizer::text(is_string($p['category'] ?? null) ? $p['category'] : null, 160),
            'external_id' => ContentSanitizer::text($this->scalar($p['productID'] ?? $p['sku'] ?? null), 120),
            'seller' => ContentSanitizer::text(is_string($seller) ? $seller : null, 160),
            'shipping_cost' => $shipping,
            'variants' => $variants,
        ];
    }

    protected function firstOffer($offers): array
    {
        if (! is_array($offers)) {
            return [];
        }
        if (isset($offers['offers']) && is_array($offers['offers']) && ! isset($offers['price'])) {
            // AggregateOffer with nested offers — keep aggregate low/high but take currency from nested if missing
            $nested = $this->firstOffer($offers['offers']);

            return array_merge($nested, array_filter($offers, fn ($v) => ! is_array($v)));
        }
        if (array_is_list($offers)) {
            $valid = array_values(array_filter($offers, fn ($o) => is_array($o) && (isset($o['price']) || isset($o['lowPrice']))));
            if (! $valid) {
                return is_array($offers[0] ?? null) ? $offers[0] : [];
            }
            usort($valid, fn ($a, $b) => (ContentSanitizer::money($a['price'] ?? $a['lowPrice']) ?? INF) <=> (ContentSanitizer::money($b['price'] ?? $b['lowPrice']) ?? INF));

            return $valid[0];
        }

        return $offers;
    }

    protected function gtin(array $node): ?string
    {
        foreach (['gtin13', 'gtin12', 'gtin14', 'gtin8', 'gtin', 'isbn'] as $key) {
            $v = preg_replace('/\D/', '', (string) $this->scalar($node[$key] ?? null));
            if (strlen($v) >= 8 && strlen($v) <= 14) {
                return $v;
            }
        }

        return null;
    }

    protected function scalar($value): ?string
    {
        if (is_array($value)) {
            $value = $value['name'] ?? $value['value'] ?? ($value[0] ?? null);
        }

        return is_scalar($value) ? (string) $value : null;
    }

    protected function fromMeta(DOMXPath $xpath): array
    {
        $meta = function (array $names) use ($xpath): ?string {
            foreach ($names as $name) {
                foreach (['property', 'name', 'itemprop'] as $attr) {
                    $node = $xpath->query("//meta[@{$attr}='{$name}']/@content")->item(0);
                    if ($node && trim($node->nodeValue) !== '') {
                        return trim($node->nodeValue);
                    }
                }
            }

            return null;
        };

        $title = $meta(['og:title', 'twitter:title']);
        if (! $title) {
            $titleNode = $xpath->query('//title')->item(0);
            $title = $titleNode?->textContent;
        }

        return [
            'name' => ContentSanitizer::text($title),
            'description' => ContentSanitizer::text($meta(['og:description', 'description']), 2000),
            'image' => $meta(['og:image', 'og:image:secure_url', 'twitter:image']),
            'price' => ContentSanitizer::money($meta(['product:price:amount', 'og:price:amount', 'price'])),
            'original_price' => ContentSanitizer::money($meta(['product:original_price:amount'])),
            'currency' => ContentSanitizer::currency($meta(['product:price:currency', 'og:price:currency', 'priceCurrency']), 'USD'),
            'availability' => AbstractProvider::normalizeAvailability($meta(['product:availability', 'og:availability', 'availability'])),
            'brand' => ContentSanitizer::text($meta(['product:brand', 'og:brand', 'brand']), 150),
            'condition' => AbstractProvider::normalizeCondition($meta(['product:condition'])),
            'gtin' => ($g = preg_replace('/\D/', '', (string) $meta(['product:upc', 'product:ean', 'gtin13']))) !== '' ? $g : null,
            'sku' => ContentSanitizer::text($meta(['product:retailer_item_id', 'sku']), 120),
            'site_name' => ContentSanitizer::text($meta(['og:site_name']), 160),
        ];
    }

    protected function absolutize(string $path, string $base): string
    {
        $b = parse_url($base);
        if (str_starts_with($path, '//')) {
            return ($b['scheme'] ?? 'https').':'.$path;
        }

        return ($b['scheme'] ?? 'https').'://'.$b['host'].'/'.ltrim($path, '/');
    }
}
