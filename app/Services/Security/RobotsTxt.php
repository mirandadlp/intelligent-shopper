<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Minimal robots.txt evaluator (User-agent groups, Allow/Disallow with longest-match precedence). */
class RobotsTxt
{
    public function __construct(protected UrlGuard $guard)
    {
    }

    public function allows(string $url): bool
    {
        $parts = parse_url($url);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        $rules = Cache::remember('robots:'.sha1($origin), now()->addHours(12), fn () => $this->fetchRules($origin));

        return self::evaluate($rules, $path);
    }

    /** @param array<int, array{0: string, 1: string}> $rules */
    public static function evaluate(array $rules, string $path): bool
    {
        $best = null;
        $bestLen = -1;
        foreach ($rules as [$type, $pattern]) {
            if ($pattern === '' && $type === 'disallow') {
                continue; // "Disallow:" (empty) means allow everything
            }
            $regex = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')).'#';
            if (preg_match($regex, $path) && strlen($pattern) > $bestLen) {
                $best = $type;
                $bestLen = strlen($pattern);
            }
        }

        return $best !== 'disallow';
    }

    /** @return array<int, array{0: string, 1: string}> */
    protected function fetchRules(string $origin): array
    {
        try {
            $this->guard->validate($origin.'/robots.txt');
            $response = Http::timeout(6)->withHeaders(['User-Agent' => config('providers.user_agent')])
                ->withOptions(['allow_redirects' => false])->get($origin.'/robots.txt');
            if (! $response->successful()) {
                return []; // no robots.txt → allowed
            }

            return self::parse($response->body(), self::agentToken());
        } catch (Throwable) {
            return [];
        }
    }

    public static function agentToken(): string
    {
        return strtolower(explode('/', (string) config('providers.user_agent'))[0]);
    }

    /** @return array<int, array{0: string, 1: string}> */
    public static function parse(string $body, string $agent): array
    {
        $groups = [];
        $index = -1;
        $lastWasAgent = false;
        foreach (preg_split('/\r?\n/', $body) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                if (! $lastWasAgent) {
                    $groups[++$index] = ['agents' => [], 'rules' => []];
                }
                $groups[$index]['agents'][] = strtolower($value);
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;
            if ($index >= 0 && in_array($field, ['allow', 'disallow'], true)) {
                $groups[$index]['rules'][] = [$field, $value];
            }
        }

        $specific = null;
        $wildcard = null;
        foreach ($groups as $group) {
            foreach ($group['agents'] as $a) {
                if ($a === '*') {
                    $wildcard = array_merge($wildcard ?? [], $group['rules']);
                } elseif (str_contains($agent, $a)) {
                    $specific = array_merge($specific ?? [], $group['rules']);
                }
            }
        }

        return $specific ?? $wildcard ?? [];
    }
}
