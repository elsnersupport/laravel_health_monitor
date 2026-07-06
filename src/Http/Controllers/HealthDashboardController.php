<?php

namespace Elsner\HealthMonitor\Http\Controllers;

use Elsner\HealthMonitor\Exceptions\PackageNotFoundException;
use Elsner\HealthMonitor\Services\AiVerdict;
use Elsner\HealthMonitor\Services\InstalledPackages;
use Elsner\HealthMonitor\Services\PackageHealthAnalyzer;
use Elsner\HealthMonitor\Services\ProjectAuditor;
use Illuminate\Http\Request;

class HealthDashboardController
{
    /**
     * Dashboard: search form + every package installed in this app.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request, InstalledPackages $installed)
    {
        return view('health-monitor::dashboard', [
            'packages' => $installed->all(),
            'laravelVersion' => $this->laravelMajor(),
            'aiAvailable' => app(AiVerdict::class)->enabled(),
            'error' => $request->query('error'),
        ]);
    }

    /**
     * Health report for a single package (any vendor/package on Packagist).
     *
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function check(Request $request, PackageHealthAnalyzer $analyzer, AiVerdict $ai)
    {
        $package = strtolower(trim((string) $request->query('package')));

        if (! preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#i', $package)) {
            return $this->fail($request, 'Invalid package name. Expected "vendor/package", e.g. spatie/laravel-permission.', 422);
        }

        $laravel = trim((string) $request->query('laravel', $this->laravelMajor()));
        $fresh = filter_var($request->query('fresh'), FILTER_VALIDATE_BOOLEAN);

        try {
            $report = $analyzer->analyze($package, $laravel !== '' ? $laravel : null, $fresh);
        } catch (PackageNotFoundException $e) {
            return $this->fail($request, $e->getMessage(), 404);
        } catch (\Exception $e) {
            return $this->fail($request, 'Failed to fetch package data: '.$e->getMessage(), 502);
        }

        if (filter_var($request->query('ai'), FILTER_VALIDATE_BOOLEAN) && $ai->enabled()) {
            $report->aiVerdict = $ai->verdict($report);
        }

        if ($this->wantsJson($request)) {
            return response()->json($report->toArray());
        }

        return view('health-monitor::report', [
            'report' => $report,
            'laravel' => $laravel,
            'statusLevel' => $this->statusLevel($report->overallScore, $report->abandoned),
            'lastUpdated' => $this->timeAgo(isset($report->metrics['last_release_at']) ? $report->metrics['last_release_at'] : null),
        ]);
    }

    /**
     * Full project audit: every installed package checked for security
     * advisories + abandonment, direct requirements health-scored, and
     * the application code scanned for malware indicators.
     *
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\JsonResponse
     */
    public function audit(Request $request, ProjectAuditor $auditor)
    {
        $laravel = trim((string) $request->query('laravel', $this->laravelMajor()));
        $fresh = filter_var($request->query('fresh'), FILTER_VALIDATE_BOOLEAN);

        $result = $auditor->audit($laravel !== '' ? $laravel : null, $fresh);

        if ($this->wantsJson($request)) {
            return response()->json($result);
        }

        return view('health-monitor::audit', [
            'audit' => $result,
            'laravel' => $laravel,
            'statusLevel' => $this->statusLevel($result['score'], $result['summary']['code_critical'] > 0),
        ]);
    }

    /**
     * @param  string  $message
     * @param  int  $status
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    protected function fail(Request $request, $message, $status)
    {
        if ($this->wantsJson($request)) {
            return response()->json(['error' => $message], $status);
        }

        return redirect()->route('health-monitor.index', ['error' => $message]);
    }

    /**
     * @return bool
     */
    protected function wantsJson(Request $request)
    {
        return $request->query('format') === 'json' || $request->wantsJson();
    }

    /**
     * Major Laravel version of the host application, e.g. "12".
     *
     * @return string
     */
    protected function laravelMajor()
    {
        $version = app()->version();

        // Lumen reports "Lumen (9.x.x) ...", plain Laravel reports "9.x.x".
        if (preg_match('/(\d+)\./', $version, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * "healthy" | "caution" | "risky" — drives the report colors.
     *
     * @param  int  $score
     * @param  bool  $abandoned
     * @return string
     */
    protected function statusLevel($score, $abandoned)
    {
        if ($abandoned) {
            return 'risky';
        }

        if ($score >= (int) config('health-monitor.thresholds.healthy', 80)) {
            return 'healthy';
        }

        if ($score >= (int) config('health-monitor.thresholds.caution', 60)) {
            return 'caution';
        }

        return 'risky';
    }

    /**
     * @param  string|null  $date
     * @return string
     */
    protected function timeAgo($date)
    {
        if (empty($date)) {
            return 'unknown';
        }

        $time = strtotime($date);

        if ($time === false) {
            return 'unknown';
        }

        $days = (int) floor((time() - $time) / 86400);

        if ($days <= 0) {
            return 'today';
        }

        if ($days === 1) {
            return '1 day ago';
        }

        if ($days < 60) {
            return $days.' days ago';
        }

        if ($days < 730) {
            return (int) round($days / 30).' months ago';
        }

        return (int) round($days / 365).' years ago';
    }
}
