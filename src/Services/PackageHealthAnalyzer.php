<?php

namespace Elsner\HealthMonitor\Services;

use DateTime;
use Elsner\HealthMonitor\Support\HealthReport;

class PackageHealthAnalyzer
{
    /** @var PackagistClient */
    protected $packagist;

    /** @var GitHubClient */
    protected $github;

    /** @var CompatibilityChecker */
    protected $compatibility;

    /** @var HealthScoreCalculator */
    protected $calculator;

    /** @var AlternativesFinder */
    protected $alternatives;

    public function __construct(
        PackagistClient $packagist,
        GitHubClient $github,
        CompatibilityChecker $compatibility,
        HealthScoreCalculator $calculator,
        AlternativesFinder $alternatives
    ) {
        $this->packagist = $packagist;
        $this->github = $github;
        $this->compatibility = $compatibility;
        $this->calculator = $calculator;
        $this->alternatives = $alternatives;
    }

    /**
     * Run the full analysis.
     *
     * @param  string  $package  vendor/package
     * @param  string|null  $laravel  Laravel version to check compatibility for
     * @param  bool  $fresh  bypass caches
     * @param  bool  $withAlternatives
     * @return HealthReport
     *
     * @throws \Elsner\HealthMonitor\Exceptions\PackageNotFoundException
     */
    public function analyze($package, $laravel = null, $fresh = false, $withAlternatives = true)
    {
        $package = strtolower(trim($package));

        $data = $this->packagist->package($package, $fresh);
        $advisories = $this->packagist->securityAdvisories($package, $fresh);
        $repo = $this->github->repo(isset($data['repository']) ? $data['repository'] : null, $fresh);

        $versions = isset($data['versions']) && is_array($data['versions']) ? $data['versions'] : [];
        $releaseStats = $this->releaseStats($versions);

        $abandoned = ! empty($data['abandoned']);
        $replacement = is_string(isset($data['abandoned']) ? $data['abandoned'] : false)
            ? $data['abandoned']
            : null;

        $metrics = [
            'latest_version' => $releaseStats['latest_version'],
            'last_release_at' => $releaseStats['last_release_at'],
            'first_release_at' => $releaseStats['first_release_at'],
            'release_count' => $releaseStats['release_count'],
            'releases_last_year' => $releaseStats['releases_last_year'],
            'downloads_total' => $this->dig($data, ['downloads', 'total'], 0),
            'downloads_monthly' => $this->dig($data, ['downloads', 'monthly'], 0),
            'dependents' => isset($data['dependents']) ? (int) $data['dependents'] : 0,
            'stars' => $repo !== null ? $repo['stars'] : (isset($data['github_stars']) ? (int) $data['github_stars'] : 0),
            'forks' => $repo !== null ? $repo['forks'] : (isset($data['github_forks']) ? (int) $data['github_forks'] : 0),
            'watchers' => $repo !== null ? $repo['watchers'] : 0,
            'open_issues' => $repo !== null ? $repo['open_issues'] : (isset($data['github_open_issues']) ? (int) $data['github_open_issues'] : 0),
            'pushed_at' => $repo !== null ? $repo['pushed_at'] : null,
            'archived' => $repo !== null ? $repo['archived'] : false,
            'license' => $repo !== null && $repo['license'] !== null
                ? $repo['license']
                : $this->licenseFromVersions($versions),
            'abandoned' => $abandoned,
            'advisory_count' => count($advisories),
        ];

        $result = $this->calculator->calculate($metrics);

        $report = new HealthReport();
        $report->package = $package;
        $report->description = isset($data['description']) ? $data['description'] : null;
        $report->scores = $result['scores'];
        $report->overallScore = $result['overall'];
        $report->status = $this->status($result['overall'], $abandoned);
        $report->metrics = $metrics;
        $report->advisories = $this->summarizeAdvisories($advisories);
        $report->abandoned = $abandoned;
        $report->replacement = $replacement;
        $report->compatibility = $laravel !== null
            ? $this->compatibility->check($versions, $laravel)
            : null;
        $report->recommendation = $this->recommendation($report);
        $report->sources = [
            'packagist' => 'https://packagist.org/packages/'.$package,
            'github' => $repo !== null ? $repo['url'] : (isset($data['repository']) ? $data['repository'] : null),
        ];

        if ($withAlternatives) {
            $report->alternatives = $this->alternatives->find($package, $data, $fresh);
        }

        return $report;
    }

    /**
     * @param  array  $versions
     * @return array
     */
    protected function releaseStats(array $versions)
    {
        $stable = $this->compatibility->stableVersionsSortedDesc($versions);

        $latestVersion = null;
        $lastReleaseAt = null;
        $firstReleaseAt = null;
        $releasesLastYear = 0;
        $yearAgo = (new DateTime('-1 year'))->getTimestamp();

        foreach ($stable as $version => $data) {
            if ($latestVersion === null) {
                $latestVersion = $version;
                $lastReleaseAt = isset($data['time']) ? $data['time'] : null;
            }

            if (isset($data['time'])) {
                $time = strtotime($data['time']);

                if ($time !== false) {
                    if ($time >= $yearAgo) {
                        $releasesLastYear++;
                    }

                    if ($firstReleaseAt === null || $time < strtotime($firstReleaseAt)) {
                        $firstReleaseAt = $data['time'];
                    }
                }
            }
        }

        return [
            'latest_version' => $latestVersion,
            'last_release_at' => $lastReleaseAt,
            'first_release_at' => $firstReleaseAt,
            'release_count' => count($stable),
            'releases_last_year' => $releasesLastYear,
        ];
    }

    /**
     * @param  int  $overall
     * @param  bool  $abandoned
     * @return string
     */
    protected function status($overall, $abandoned)
    {
        if ($abandoned) {
            return 'Abandoned / Avoid';
        }

        if ($overall >= (int) config('health-monitor.thresholds.healthy', 80)) {
            return 'Active / Safe';
        }

        if ($overall >= (int) config('health-monitor.thresholds.caution', 60)) {
            return 'Aging / Caution';
        }

        return 'Risky / Avoid';
    }

    /**
     * @param  HealthReport  $report
     * @return string
     */
    protected function recommendation(HealthReport $report)
    {
        if ($report->abandoned) {
            return $report->replacement !== null
                ? 'Abandoned by its maintainer. Use '.$report->replacement.' instead.'
                : 'Abandoned by its maintainer. Look for an actively maintained alternative.';
        }

        if (! empty($report->metrics['archived'])) {
            return 'The GitHub repository is archived — no future updates. Plan a migration.';
        }

        if ($report->overallScore >= (int) config('health-monitor.thresholds.healthy', 80)) {
            return 'Healthy and actively maintained. Safe to install.';
        }

        if ($report->overallScore >= (int) config('health-monitor.thresholds.caution', 60)) {
            return 'Usable, but shows signs of slowing down. Review recent activity before committing.';
        }

        return 'Weak health signals. Prefer a better maintained alternative if one exists.';
    }

    /**
     * @param  array  $advisories
     * @return array
     */
    protected function summarizeAdvisories(array $advisories)
    {
        $summary = [];

        foreach ($advisories as $advisory) {
            $summary[] = [
                'title' => isset($advisory['title']) ? $advisory['title'] : 'Security advisory',
                'cve' => isset($advisory['cve']) ? $advisory['cve'] : null,
                'affected_versions' => isset($advisory['affectedVersions']) ? $advisory['affectedVersions'] : null,
                'link' => isset($advisory['link']) ? $advisory['link'] : null,
            ];
        }

        return $summary;
    }

    /**
     * @param  array  $versions
     * @return string|null
     */
    protected function licenseFromVersions(array $versions)
    {
        foreach ($versions as $data) {
            if (! empty($data['license'])) {
                return is_array($data['license']) ? implode(', ', $data['license']) : (string) $data['license'];
            }
        }

        return null;
    }

    /**
     * @param  array  $data
     * @param  array  $path
     * @param  mixed  $default
     * @return mixed
     */
    protected function dig(array $data, array $path, $default)
    {
        foreach ($path as $key) {
            if (! is_array($data) || ! isset($data[$key])) {
                return $default;
            }

            $data = $data[$key];
        }

        return $data;
    }
}
