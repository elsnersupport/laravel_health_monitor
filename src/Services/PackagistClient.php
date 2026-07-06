<?php

namespace Elsner\HealthMonitor\Services;

use Elsner\HealthMonitor\Exceptions\PackageNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PackagistClient
{
    const BASE = 'https://packagist.org';

    /**
     * Full package metadata: versions (with requires), downloads,
     * github stars, dependents, repository URL, abandoned flag.
     *
     * @param  string  $package  vendor/package
     * @param  bool  $fresh  bypass cache
     * @return array
     *
     * @throws PackageNotFoundException
     */
    public function package($package, $fresh = false)
    {
        $data = $this->cached('pkg:'.$package, $fresh, function () use ($package) {
            $response = $this->http()->get(self::BASE.'/packages/'.$package.'.json');

            if ($response->status() === 404) {
                return ['__not_found' => true];
            }

            $response->throw();

            return $response->json();
        });

        if (isset($data['__not_found']) || ! isset($data['package'])) {
            throw PackageNotFoundException::for($package);
        }

        return $data['package'];
    }

    /**
     * Security advisories reported to Packagist for the package.
     *
     * @param  string  $package
     * @param  bool  $fresh
     * @return array list of advisories
     */
    public function securityAdvisories($package, $fresh = false)
    {
        $data = $this->cached('adv:'.$package, $fresh, function () use ($package) {
            $response = $this->http()->get(self::BASE.'/api/security-advisories/', [
                'packages' => [$package],
            ]);

            if (! $response->successful()) {
                return [];
            }

            return $response->json();
        });

        return isset($data['advisories'][$package]) ? $data['advisories'][$package] : [];
    }

    /**
     * Security advisories for many packages at once (one HTTP request
     * per chunk of 50). Used by the project audit.
     *
     * @param  array  $packages  list of vendor/package names
     * @param  bool  $fresh
     * @return array<string,array> package => list of advisories
     */
    public function securityAdvisoriesBatch(array $packages, $fresh = false)
    {
        $packages = array_values(array_unique($packages));
        sort($packages);

        $result = [];

        foreach (array_chunk($packages, 50) as $chunk) {
            $key = 'adv-batch:'.hash('sha256', implode(',', $chunk));

            $data = $this->cached($key, $fresh, function () use ($chunk) {
                $response = $this->http()->get(self::BASE.'/api/security-advisories/', [
                    'packages' => $chunk,
                ]);

                if (! $response->successful()) {
                    return [];
                }

                return $response->json();
            });

            if (isset($data['advisories']) && is_array($data['advisories'])) {
                foreach ($data['advisories'] as $name => $advisories) {
                    $result[$name] = is_array($advisories) ? $advisories : [];
                }
            }
        }

        return $result;
    }

    /**
     * Search Packagist. Used for alternative suggestions.
     *
     * @param  string  $query
     * @param  int  $perPage
     * @param  bool  $fresh
     * @return array list of ['name', 'description', 'downloads', 'favers', ...]
     */
    public function search($query, $perPage = 10, $fresh = false)
    {
        $data = $this->cached('search:'.$query.':'.$perPage, $fresh, function () use ($query, $perPage) {
            $response = $this->http()->get(self::BASE.'/search.json', [
                'q' => $query,
                'per_page' => $perPage,
            ]);

            if (! $response->successful()) {
                return [];
            }

            return $response->json();
        });

        return isset($data['results']) ? $data['results'] : [];
    }

    /**
     * @return \Illuminate\Http\Client\PendingRequest
     */
    protected function http()
    {
        return Http::withHeaders([
            'User-Agent' => 'laravel-health-monitor (https://github.com/elsner/laravel-health-monitor)',
        ])->timeout((int) config('health-monitor.http.timeout', 15));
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
