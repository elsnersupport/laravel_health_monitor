<?php

namespace Elsner\HealthMonitor\Services;

use Composer\Semver\Semver;

class CompatibilityChecker
{
    /**
     * Packages whose constraint on any of these means "supports Laravel X".
     *
     * @var array
     */
    protected $laravelPackages = [
        'laravel/framework',
        'illuminate/support',
        'illuminate/contracts',
        'illuminate/database',
        'illuminate/console',
        'illuminate/http',
    ];

    /**
     * Check whether the package works on a given Laravel major version.
     *
     * @param  array  $versions  Packagist "versions" map (version => data)
     * @param  string|int  $laravel  e.g. "10" or "10.2"
     * @return array{
     *     laravel: string,
     *     latest_version: string|null,
     *     latest_compatible: bool|null,
     *     compatible_version: string|null,
     *     constraint: string|null
     * }
     */
    public function check(array $versions, $laravel)
    {
        $laravel = $this->normalizeLaravelVersion($laravel);
        $stable = $this->stableVersionsSortedDesc($versions);

        $latestVersion = null;
        $latestCompatible = null;
        $latestConstraint = null;
        $compatibleVersion = null;

        foreach ($stable as $version => $data) {
            $constraint = $this->laravelConstraint($data);

            if ($latestVersion === null) {
                $latestVersion = $version;
                $latestConstraint = $constraint;

                // No detectable Laravel requirement — framework-agnostic package.
                $latestCompatible = $constraint === null ? null : $this->satisfies($constraint, $laravel);

                if ($latestCompatible !== false) {
                    $compatibleVersion = $version;
                    break;
                }

                continue;
            }

            if ($constraint === null || $this->satisfies($constraint, $laravel)) {
                $compatibleVersion = $version;
                break;
            }
        }

        return [
            'laravel' => $laravel,
            'latest_version' => $latestVersion,
            'latest_compatible' => $latestCompatible,
            'compatible_version' => $compatibleVersion,
            'constraint' => $latestConstraint,
        ];
    }

    /**
     * Stable releases, newest first (dev/alpha/beta/RC excluded).
     *
     * @param  array  $versions
     * @return array
     */
    public function stableVersionsSortedDesc(array $versions)
    {
        $stable = [];

        foreach ($versions as $version => $data) {
            if ($this->isStable($version)) {
                $stable[$version] = $data;
            }
        }

        uksort($stable, function ($a, $b) {
            return version_compare(ltrim($b, 'vV'), ltrim($a, 'vV'));
        });

        return $stable;
    }

    /**
     * @param  string  $version
     * @return bool
     */
    public function isStable($version)
    {
        if (strpos($version, 'dev-') === 0 || substr($version, -4) === '-dev') {
            return false;
        }

        return ! preg_match('/(alpha|beta|rc|dev)/i', $version);
    }

    /**
     * Constraint the version places on Laravel, or null when it has none.
     *
     * @param  array  $versionData
     * @return string|null
     */
    public function laravelConstraint(array $versionData)
    {
        $require = isset($versionData['require']) && is_array($versionData['require'])
            ? $versionData['require']
            : [];

        foreach ($this->laravelPackages as $name) {
            if (isset($require[$name])) {
                return $require[$name];
            }
        }

        // Any other illuminate/* component still pins the Laravel version.
        foreach ($require as $name => $constraint) {
            if (strpos($name, 'illuminate/') === 0) {
                return $constraint;
            }
        }

        return null;
    }

    /**
     * Does the constraint allow the given Laravel major version?
     *
     * Tested against a spread of patch releases so constraints like
     * "^10.40" still count as Laravel 10 support.
     *
     * @param  string  $constraint
     * @param  string  $laravel  normalized, e.g. "10"
     * @return bool
     */
    public function satisfies($constraint, $laravel)
    {
        $candidates = [
            $laravel.'.0.0',
            $laravel.'.20.0',
            $laravel.'.48.0',
            $laravel.'.99.99',
        ];

        foreach ($candidates as $candidate) {
            try {
                if (Semver::satisfies($candidate, $constraint)) {
                    return true;
                }
            } catch (\Exception $e) {
                // Malformed constraint — treat as not satisfied.
                return false;
            }
        }

        return false;
    }

    /**
     * "10", "v10", "10.2" => "10"
     *
     * @param  string|int  $laravel
     * @return string
     */
    public function normalizeLaravelVersion($laravel)
    {
        $laravel = ltrim(trim((string) $laravel), 'vV');
        $parts = explode('.', $laravel);

        return $parts[0] !== '' ? $parts[0] : '0';
    }
}
