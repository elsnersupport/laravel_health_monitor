<?php

namespace Elsner\HealthMonitor\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GitHubClient
{
    const BASE = 'https://api.github.com';

    /**
     * Repository stats for a GitHub repo URL. Returns null when the
     * repository is not hosted on GitHub or the API is unreachable —
     * the analyzer degrades gracefully to Packagist-only data.
     *
     * @param  string|null  $repositoryUrl
     * @param  bool  $fresh
     * @return array|null
     */
    public function repo($repositoryUrl, $fresh = false)
    {
        $slug = $this->slugFromUrl($repositoryUrl);

        if ($slug === null) {
            return null;
        }

        $data = $this->cached('repo:'.$slug, $fresh, function () use ($slug) {
            $request = Http::withHeaders([
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'laravel-health-monitor',
            ])->timeout((int) config('health-monitor.http.timeout', 15));

            $token = config('health-monitor.github_token');

            if (! empty($token)) {
                $request = $request->withToken($token);
            }

            $response = $request->get(self::BASE.'/repos/'.$slug);

            if (! $response->successful()) {
                return ['__unavailable' => true];
            }

            return $response->json();
        });

        if (! is_array($data) || isset($data['__unavailable'])) {
            return null;
        }

        return [
            'slug' => $slug,
            'stars' => isset($data['stargazers_count']) ? (int) $data['stargazers_count'] : 0,
            'forks' => isset($data['forks_count']) ? (int) $data['forks_count'] : 0,
            'watchers' => isset($data['subscribers_count']) ? (int) $data['subscribers_count'] : 0,
            'open_issues' => isset($data['open_issues_count']) ? (int) $data['open_issues_count'] : 0,
            'pushed_at' => isset($data['pushed_at']) ? $data['pushed_at'] : null,
            'archived' => ! empty($data['archived']),
            'license' => isset($data['license']['spdx_id']) ? $data['license']['spdx_id'] : null,
            'url' => 'https://github.com/'.$slug,
        ];
    }

    /**
     * Extract "owner/repo" from a repository URL.
     *
     * @param  string|null  $url
     * @return string|null
     */
    public function slugFromUrl($url)
    {
        if (empty($url) || strpos($url, 'github.com') === false) {
            return null;
        }

        if (! preg_match('#github\.com[/:]([^/]+)/([^/]+?)(?:\.git)?/?$#i', $url, $matches)) {
            return null;
        }

        return $matches[1].'/'.$matches[2];
    }

    /**
     * @param  string  $key
     * @param  bool  $fresh
     * @param  \Closure  $callback
     * @return mixed
     */
    protected function cached($key, $fresh, $callback)
    {
        $ttl = (int) config('health-monitor.cache.ttl', 3600);
        $cacheKey = config('health-monitor.cache.prefix', 'health-monitor').':'.$key;

        if ($fresh || $ttl <= 0) {
            Cache::forget($cacheKey);

            return $callback();
        }

        return Cache::remember($cacheKey, $ttl, $callback);
    }
}
