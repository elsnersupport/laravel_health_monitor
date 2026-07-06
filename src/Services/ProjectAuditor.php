<?php

namespace Elsner\HealthMonitor\Services;

use Composer\Semver\Semver;

/**
 * Full project audit for the web dashboard:
 *
 *   1. Every installed package (composer.lock) is checked against the
 *      Packagist security-advisory database and for abandoned flags.
 *   2. Direct requirements additionally get a full 0-100 health score
 *      (capped, to respect GitHub API rate limits).
 *   3. The application's own code is scanned for malware indicators
 *      and hygiene problems (CodeScanner).
 *
 * Everything is summarized into one 0-100 project score.
 */
class ProjectAuditor
{
    /** @var InstalledPackages */
    protected $installed;

    /** @var PackagistClient */
    protected $packagist;

    /** @var PackageHealthAnalyzer */
    protected $analyzer;

    /** @var CodeScanner */
    protected $scanner;

    public function __construct(
        InstalledPackages $installed,
        PackagistClient $packagist,
        PackageHealthAnalyzer $analyzer,
        CodeScanner $scanner
    ) {
        $this->installed = $installed;
        $this->packagist = $packagist;
        $this->analyzer = $analyzer;
        $this->scanner = $scanner;
    }

    /**
     * @param  string|null  $laravel  Laravel version for compatibility context
     * @param  bool  $fresh  bypass caches
     * @return array
     */
    public function audit($laravel = null, $fresh = false)
    {
        $packages = $this->installed->all();
        $names = array_column($packages, 'name');

        // 1. Security advisories for EVERY installed package, batched.
        $advisories = count($names) > 0
            ? $this->packagist->securityAdvisoriesBatch($names, $fresh)
            : [];

        $vulnerable = [];
        $abandoned = [];

        foreach ($packages as &$package) {
            $list = isset($advisories[$package['name']]) ? $advisories[$package['name']] : [];

            // Packagist returns every advisory ever filed for the package —
            // keep only the ones whose affectedVersions match the version
            // actually installed.
            $installedVersion = $package['version'];
            $list = array_values(array_filter($list, function ($advisory) use ($installedVersion) {
                return $this->advisoryAffects($advisory, $installedVersion);
            }));

            $package['advisories'] = count($list);
            $package['advisory_titles'] = array_slice(array_map(function ($advisory) {
                return isset($advisory['title']) ? $advisory['title'] : 'Security advisory';
            }, $list), 0, 3);

            if ($package['advisories'] > 0) {
                $vulnerable[] = $package;
            }

            if (! empty($package['abandoned'])) {
                $abandoned[] = $package;
            }
        }
        unset($package);

        // 2. Full health score for direct requirements (capped).
        $health = $this->healthScores($packages, $laravel, $fresh);

        // 3. Scan the application's own code.
        $scan = $this->scanner->scan();

        $critical = $this->countBySeverity($scan['findings'], 'critical');
        $warnings = $this->countBySeverity($scan['findings'], 'warning');
        $hygieneFailed = array_values(array_filter($scan['hygiene'], function ($check) {
            return ! $check['ok'];
        }));

        $score = $this->score(count($vulnerable), count($abandoned), $critical, $warnings, count($hygieneFailed), $health['checked']);

        return [
            'score' => $score,
            'status' => $this->status($score, $critical, count($vulnerable)),
            'summary' => [
                'packages_total' => count($packages),
                'packages_vulnerable' => count($vulnerable),
                'packages_abandoned' => count($abandoned),
                'health_checked' => count($health['checked']),
                'health_skipped' => $health['skipped'],
                'files_scanned' => $scan['files_scanned'],
                'scan_truncated' => $scan['truncated'],
                'code_critical' => $critical,
                'code_warnings' => $warnings,
                'code_info' => $this->countBySeverity($scan['findings'], 'info'),
                'hygiene_failed' => count($hygieneFailed),
            ],
            'packages' => $packages,
            'vulnerable' => $vulnerable,
            'abandoned' => $abandoned,
            'health' => $health['checked'],
            'health_errors' => $health['errors'],
            'scan' => $scan,
        ];
    }

    /**
     * Does the advisory's affectedVersions constraint cover the
     * installed version? Unparseable constraints or versions count as
     * affected — better a false alarm than a silently ignored CVE.
     *
     * @param  array  $advisory
     * @param  string  $version  installed version, e.g. "v10.3.1"
     * @return bool
     */
    protected function advisoryAffects(array $advisory, $version)
    {
        $constraint = isset($advisory['affectedVersions']) ? $advisory['affectedVersions'] : null;

        if (! is_string($constraint) || trim($constraint) === '') {
            return true;
        }

        // dev-main, branch aliases etc. cannot be compared reliably.
        if (! preg_match('/^v?\d+(\.\d+)*/', $version)) {
            return true;
        }

        try {
            return Semver::satisfies($version, $constraint);
        } catch (\Exception $e) {
            return true;
        }
    }

    /**
     * Full analyzer run for direct packages, up to the configured cap.
     * Each run is cached by the underlying clients, so repeat audits
     * are cheap.
     *
     * @param  array  $packages
     * @param  string|null  $laravel
     * @param  bool  $fresh
     * @return array{checked: array, errors: array, skipped: int}
     */
    protected function healthScores(array $packages, $laravel, $fresh)
    {
        $cap = (int) config('health-monitor.audit.max_health_checks', 25);

        $direct = array_values(array_filter($packages, function ($package) {
            return $package['direct'] && empty($package['local']);
        }));

        $checked = [];
        $errors = [];

        foreach (array_slice($direct, 0, $cap) as $package) {
            try {
                $report = $this->analyzer->analyze($package['name'], $laravel, $fresh, false);

                $checked[] = [
                    'name' => $package['name'],
                    'installed_version' => $package['version'],
                    'score' => $report->overallScore,
                    'status' => $report->status,
                    'latest_version' => isset($report->metrics['latest_version']) ? $report->metrics['latest_version'] : null,
                    'abandoned' => $report->abandoned,
                    'advisories' => count($report->advisories),
                ];
            } catch (\Exception $e) {
                $errors[] = ['name' => $package['name'], 'error' => $e->getMessage()];
            }
        }

        usort($checked, function ($a, $b) {
            return $a['score'] - $b['score']; // worst first — that is what needs attention
        });

        return [
            'checked' => $checked,
            'errors' => $errors,
            'skipped' => max(0, count($direct) - $cap),
        ];
    }

    /**
     * One 0-100 number for the whole project. Starts at 100 and loses
     * points for every class of problem; floors at 0.
     *
     * @return int
     */
    protected function score($vulnerable, $abandoned, $critical, $warnings, $hygieneFailed, array $health)
    {
        $score = 100;

        $score -= 20 * min($vulnerable, 3);      // packages with known CVEs
        $score -= 10 * min($abandoned, 3);       // abandoned dependencies
        $score -= 20 * min($critical, 4);        // malware indicators in code
        $score -= 3 * min($warnings, 10);        // risky code patterns
        $score -= 8 * min($hygieneFailed, 3);    // debug mode, exposed .env, ...

        // Unhealthy direct dependencies drag the score down a little too.
        foreach ($health as $package) {
            if ($package['score'] < (int) config('health-monitor.thresholds.caution', 60)) {
                $score -= 3;
            }
        }

        return max(0, min(100, $score));
    }

    /**
     * @param  int  $score
     * @param  int  $critical
     * @param  int  $vulnerable
     * @return string
     */
    protected function status($score, $critical, $vulnerable)
    {
        if ($critical > 0) {
            return 'Malware indicators found';
        }

        if ($vulnerable > 0) {
            return 'Vulnerable dependencies';
        }

        if ($score >= (int) config('health-monitor.thresholds.healthy', 80)) {
            return 'Healthy project';
        }

        if ($score >= (int) config('health-monitor.thresholds.caution', 60)) {
            return 'Needs attention';
        }

        return 'At risk';
    }

    /**
     * @param  array  $findings
     * @param  string  $severity
     * @return int
     */
    protected function countBySeverity(array $findings, $severity)
    {
        return count(array_filter($findings, function ($finding) use ($severity) {
            return $finding['severity'] === $severity;
        }));
    }
}
