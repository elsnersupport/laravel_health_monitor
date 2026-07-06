<?php

namespace Elsner\HealthMonitor\Services;

class AlternativesFinder
{
    /** @var PackagistClient */
    protected $packagist;

    public function __construct(PackagistClient $packagist)
    {
        $this->packagist = $packagist;
    }

    /**
     * Similar packages by usage, derived from the package's own
     * keywords/name via Packagist search. The package itself and
     * same-vendor siblings are excluded.
     *
     * @param  string  $package  vendor/package
     * @param  array  $packageData  Packagist package payload
     * @param  bool  $fresh
     * @return array list of ['name', 'description', 'downloads']
     */
    public function find($package, array $packageData, $fresh = false)
    {
        $limit = (int) config('health-monitor.alternatives.limit', 3);
        $vendor = explode('/', $package)[0];

        $results = [];

        foreach ($this->queries($package, $packageData) as $query) {
            foreach ($this->packagist->search($query, 12, $fresh) as $result) {
                $name = isset($result['name']) ? $result['name'] : null;

                if ($name === null || $name === $package) {
                    continue;
                }

                if (strpos($name, $vendor.'/') === 0) {
                    continue;
                }

                if (isset($results[$name])) {
                    continue;
                }

                $results[$name] = [
                    'name' => $name,
                    'description' => isset($result['description']) ? $result['description'] : '',
                    'downloads' => isset($result['downloads']) ? (int) $result['downloads'] : 0,
                ];
            }

            if (count($results) >= $limit * 3) {
                break;
            }
        }

        $results = array_values($results);

        usort($results, function ($a, $b) {
            return $b['downloads'] - $a['downloads'];
        });

        return array_slice($results, 0, $limit);
    }

    /**
     * Search queries, most specific first.
     *
     * @param  string  $package
     * @param  array  $packageData
     * @return array
     */
    protected function queries($package, array $packageData)
    {
        $queries = [];

        // Meaningful keywords from the latest version.
        $keywords = $this->latestKeywords($packageData);

        if (count($keywords) > 0) {
            $queries[] = 'laravel '.implode(' ', array_slice($keywords, 0, 2));
        }

        // Name-derived query: "spatie/laravel-permission" => "laravel permission".
        $short = explode('/', $package);
        $short = str_replace(['-', '_'], ' ', end($short));
        $short = trim(preg_replace('/\b(laravel|php|package)\b/i', '', $short));

        if ($short !== '') {
            $queries[] = 'laravel '.$short;
        }

        return array_values(array_unique($queries));
    }

    /**
     * @param  array  $packageData
     * @return array
     */
    protected function latestKeywords(array $packageData)
    {
        $versions = isset($packageData['versions']) && is_array($packageData['versions'])
            ? $packageData['versions']
            : [];

        $ignore = ['laravel', 'php', 'package'];

        foreach ($versions as $data) {
            if (! empty($data['keywords']) && is_array($data['keywords'])) {
                $keywords = array_filter($data['keywords'], function ($keyword) use ($ignore) {
                    return ! in_array(strtolower($keyword), $ignore, true);
                });

                if (count($keywords) > 0) {
                    return array_values($keywords);
                }
            }
        }

        return [];
    }
}
