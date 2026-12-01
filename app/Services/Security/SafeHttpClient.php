<?php

namespace App\Services\Security;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client for user-supplied / third-party URLs.
 * Every hop (including redirects) is validated by UrlGuard and the TCP connection is pinned
 * to the validated IP to defeat DNS-rebinding. Response size and time are limited.
 */
class SafeHttpClient
{
    public function __construct(protected UrlGuard $guard, protected RobotsTxt $robots)
    {
    }

    /**
     * @throws UnsafeUrlException
     * @throws \RuntimeException when blocked by robots.txt or the response is too large
     */
    public function get(string $url, array $headers = [], bool $checkRobots = true): Response
    {
        $maxRedirects = (int) config('security.url_guard.max_redirects', 3);
        $maxBytes = (int) config('providers.max_response_bytes', 3 * 1024 * 1024);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $target = $this->guard->validate($url);

            if ($checkRobots && config('providers.respect_robots_txt') && ! $this->robots->allows($url)) {
                throw new BlockedByRobotsException('This retailer does not permit automated access to this page (robots.txt).');
            }

            $response = $this->request($target, $headers);

            if ($response->redirect()) {
                $location = $response->header('Location');
                if (! $location) {
                    return $response;
                }
                $url = $this->absolutize($location, $url);

                continue;
            }

            $length = (int) $response->header('Content-Length');
            if ($length > $maxBytes || strlen($response->body()) > $maxBytes) {
                throw new \RuntimeException('The response was too large to process.');
            }

            return $response;
        }

        throw new UnsafeUrlException('Too many redirects.');
    }

    protected function request(array $target, array $headers): Response
    {
        $options = ['allow_redirects' => false];
        if (defined('CURLOPT_RESOLVE')) {
            $options['curl'] = [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$target['ip']]];
        }

        return Http::withOptions($options)
            ->timeout((int) config('providers.http_timeout', 12))
            ->connectTimeout(5)
            ->withHeaders(array_merge([
                'User-Agent' => config('providers.user_agent'),
                'Accept' => 'text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.8',
            ], $headers))
            ->get($target['url']);
    }

    protected function absolutize(string $location, string $base): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $b = parse_url($base);
        $origin = $b['scheme'].'://'.$b['host'].(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($location, '//')) {
            return $b['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = isset($b['path']) ? preg_replace('#/[^/]*$#', '/', $b['path']) : '/';

        return $origin.$path.$location;
    }
}
