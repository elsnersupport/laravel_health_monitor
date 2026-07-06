<?php

namespace Elsner\HealthMonitor\Tests;

use Elsner\HealthMonitor\Services\HealthScoreCalculator;

class HealthScoreCalculatorTest extends TestCase
{
    /** @var HealthScoreCalculator */
    protected $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new HealthScoreCalculator();
    }

    protected function healthyMetrics()
    {
        return [
            'latest_version' => '8.0.0',
            'last_release_at' => gmdate('c', time() - 7 * 86400),
            'first_release_at' => gmdate('c', time() - 6 * 365 * 86400),
            'release_count' => 120,
            'releases_last_year' => 14,
            'downloads_total' => 99000000,
            'downloads_monthly' => 4000000,
            'dependents' => 900,
            'stars' => 12900,
            'forks' => 1800,
            'watchers' => 250,
            'open_issues' => 10,
            'pushed_at' => gmdate('c', time() - 2 * 86400),
            'archived' => false,
            'license' => 'MIT',
            'abandoned' => false,
            'advisory_count' => 0,
        ];
    }

    public function test_popular_maintained_package_scores_high()
    {
        $result = $this->calculator->calculate($this->healthyMetrics());

        $this->assertGreaterThanOrEqual(85, $result['overall']);
        $this->assertGreaterThanOrEqual(90, $result['scores']['maintenance']);
        $this->assertSame(100, $result['scores']['security']);
    }

    public function test_abandoned_package_scores_zero_on_maintenance_and_security()
    {
        $metrics = array_merge($this->healthyMetrics(), ['abandoned' => true]);

        $result = $this->calculator->calculate($metrics);

        $this->assertSame(0, $result['scores']['maintenance']);
        $this->assertSame(0, $result['scores']['security']);
        $this->assertLessThan(60, $result['overall']);
    }

    public function test_stale_package_scores_low_on_maintenance()
    {
        $metrics = array_merge($this->healthyMetrics(), [
            'last_release_at' => gmdate('c', time() - 3 * 365 * 86400),
            'releases_last_year' => 0,
            'pushed_at' => gmdate('c', time() - 2 * 365 * 86400),
        ]);

        $result = $this->calculator->calculate($metrics);

        $this->assertLessThanOrEqual(20, $result['scores']['maintenance']);
    }

    public function test_advisories_reduce_security_score()
    {
        $metrics = array_merge($this->healthyMetrics(), ['advisory_count' => 2]);

        $result = $this->calculator->calculate($metrics);

        $this->assertSame(70, $result['scores']['security']);
    }

    public function test_unknown_package_scores_near_zero()
    {
        $result = $this->calculator->calculate([
            'latest_version' => '0.1.0',
            'last_release_at' => null,
            'first_release_at' => null,
            'release_count' => 1,
            'releases_last_year' => 0,
            'downloads_total' => 4,
            'downloads_monthly' => 0,
            'dependents' => 0,
            'stars' => 0,
            'forks' => 0,
            'watchers' => 0,
            'open_issues' => 0,
            'pushed_at' => null,
            'archived' => false,
            'license' => null,
            'abandoned' => false,
            'advisory_count' => 0,
        ]);

        $this->assertLessThan(50, $result['overall']);
    }

    public function test_scores_stay_within_bounds()
    {
        $result = $this->calculator->calculate($this->healthyMetrics());

        foreach ($result['scores'] as $score) {
            $this->assertGreaterThanOrEqual(0, $score);
            $this->assertLessThanOrEqual(100, $score);
        }

        $this->assertGreaterThanOrEqual(0, $result['overall']);
        $this->assertLessThanOrEqual(100, $result['overall']);
    }
}
