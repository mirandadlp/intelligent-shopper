<?php

namespace App\Services\Security;

use Closure;

/**
 * Server-side URL validation and SSRF protection.
 *
 * Rules: http/https only, no embedded credentials, standard ports only, host must not be
 * a blocked name, and every resolved IP address must be public (no loopback, private,
 * link-local, carrier-grade NAT, multicast, reserved or cloud metadata ranges).
 */
class UrlGuard
{
    /** @var Closure(string): array<int, string>|null */
    protected ?Closure $resolver = null;

    public function __construct(protected array $config = [])
    {
        $this->config = $config ?: (array) config('security.url_guard', []);
    }

    /** Override DNS resolution (used by tests). */
    public function setResolver(?Closure $resolver): static
    {
        $this->resolver = $resolver;

        return $this;
    }

    /**
     * Validate a URL and return its parts plus the resolved public IP to pin the connection to.
     *
     * @return array{url: string, scheme: string, host: string, port: int, ip: string}
     *
     * @throws UnsafeUrlException
     */
    public function validate(string $url): array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2000) {
            throw new UnsafeUrlException('The URL is empty or too long.');
        }
        if (preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
            throw new UnsafeUrlException('The URL contains invalid characters.');
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new UnsafeUrlException('The URL is malformed.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Only http and https URLs are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('URLs with embedded credentials are not allowed.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, $this->config['allowed_ports'] ?? [80, 443], true)) {
            throw new UnsafeUrlException('Non-standard ports are not allowed.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $host = trim($host, '[]');
        if (in_array($host, $this->config['blocked_hosts'] ?? [], true) || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            throw new UnsafeUrlException('This host is not allowed.');
        }

        // Reject numeric host tricks such as decimal/octal/hex IPv4 ("2130706433", "0x7f.1").
        if (preg_match('/^(0x[0-9a-f]+|\d+)(\.(0x[0-9a-f]+|\d+)){0,2}$/i', $host) && ! filter_var($host, FILTER_VALIDATE_IP)) {
            throw new UnsafeUrlException('Numeric host formats are not allowed.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if ($ips === []) {
            throw new UnsafeUrlException('The host could not be resolved.');
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeUrlException('The URL resolves to a private or reserved network address.');
            }
        }

        return ['url' => $url, 'scheme' => $scheme, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    public function isSafe(string $url): bool
    {
        try {
            $this->validate($url);

            return true;
        } catch (UnsafeUrlException) {
            return false;
        }
    }

    public function isPublicIp(string $ip): bool
    {
        if (! empty($this->config['allow_private_networks'])) {
            return filter_var($ip, FILTER_VALIDATE_IP) !== false;
        }

        // IPv4-mapped IPv6 (::ffff:127.0.0.1) — validate the embedded IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            $blocked = [
                ['100.64.0.0', 10],  // carrier-grade NAT
                ['169.254.0.0', 16], // link-local / cloud metadata
                ['192.0.0.0', 24],
                ['192.0.2.0', 24],
                ['198.18.0.0', 15],
                ['198.51.100.0', 24],
                ['203.0.113.0', 24],
                ['224.0.0.0', 4],    // multicast
                ['0.0.0.0', 8],
            ];
            foreach ($blocked as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }
        } else {
            $lower = strtolower($ip);
            if ($lower === '::1' || $lower === '::' || str_starts_with($lower, 'fe80') || str_starts_with($lower, 'fc')
                || str_starts_with($lower, 'fd') || str_starts_with($lower, 'ff')) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> */
    protected function resolve(string $host): array
    {
        if ($this->resolver) {
            return ($this->resolver)($host);
        }

        $ips = gethostbynamel($host) ?: [];
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($aaaa as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
