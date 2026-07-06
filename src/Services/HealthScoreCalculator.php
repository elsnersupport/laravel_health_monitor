<?php

namespace Elsner\HealthMonitor\Services;

use DateTime;

/**
 * Scores a package 0-100 across five dimensions, all derived from
 * real Packagist + GitHub data:
 *
 *   Maintenance - release recency & frequency, repo activity
 *   Community   - stars, forks, watchers
 *   Usage       - total/monthly downloads, dependents
 *   Stability   - 1.0+ releases, release history depth
 *   Security    - known advisories, abandoned/archived flags
 */
class HealthScoreCalculator
{
    /** @var array<string,float> dimension => weight */
    protected $weights = [
        'maintenance' => 0.30,
        'community' => 0.15,
        'usage' => 0.20,
        'stability' => 0.15,
        'security' => 0.20,
    ];

    /**
     * @param  array  $metrics  see PackageHealthAnalyzer for the shape
     * @return array{scores: array<string,int>, overall: int}
     */
    public function calculate(array $metrics)
    {
        $scores = [
            'maintenance' => $this->maintenance($metrics),
            'community' => $this->community($metrics),
            'usage' => $this->usage($metrics),
            'stability' => $this->stability($metrics),
            'security' => $this->security($metrics),
        ];

        $overall = 0.0;

        foreach ($scores as $dimension => $score) {
            $overall += $score * $this->weights[$dimension];
        }

        return [
            'scores' => $scores,
            'overall' => (int) round($overall),
        ];
    }

    /**
     * @param  array  $metrics
     * @return int
     */
    protected function maintenance(array $metrics)
    {
        if (! empty($metrics['abandoned']) || ! empty($metrics['archived'])) {
            return 0;
        }

        $score = 0;

        // Recency of the last release (max 45).
        $days = $this->daysSince(isset($metrics['last_release_at']) ? $metrics['last_release_at'] : null);

        if ($days !== null) {
            if ($days <= 30) {
                $score += 45;
            } elseif ($days <= 90) {
                $score += 38;
            } elseif ($days <= 180) {
                $score += 28;
            } elseif ($days <= 365) {
                $score += 15;
            } elseif ($days <= 730) {
                $score += 5;
            }
        }

        // Releases within the last 12 months (max 35).
        $recent = isset($metrics['releases_last_year']) ? (int) $metrics['releases_last_year'] : 0;

        if ($recent >= 12) {
            $score += 35;
        } elseif ($recent >= 6) {
            $score += 28;
        } elseif ($recent >= 3) {
            $score += 20;
        } elseif ($recent >= 1) {
            $score += 12;
        }

        // Recent repository push (max 20) — catches active repos between releases.
        $pushDays = $this->daysSince(isset($metrics['pushed_at']) ? $metrics['pushed_at'] : null);

        if ($pushDays !== null) {
            if ($pushDays <= 30) {
                $score += 20;
            } elseif ($pushDays <= 90) {
                $score += 14;
            } elseif ($pushDays <= 365) {
                $score += 6;
            }
        } elseif ($days !== null && $days <= 90) {
            // No GitHub data; give benefit of the doubt to recently released packages.
            $score += 10;
        }

        return $this->clamp($score);
    }

    /**
     * @param  array  $metrics
     * @return int
     */
    protected function community(array $metrics)
    {
        $stars = isset($metrics['stars']) ? (int) $metrics['stars'] : 0;
        $forks = isset($metrics['forks']) ? (int) $metrics['forks'] : 0;
        $watchers = isset($metrics['watchers']) ? (int) $metrics['watchers'] : 0;

        // Log scales: 10k stars => 60, 1k => 45, 100 => 30, 10 => 15.
        $score = $this->logScale($stars, 10000, 60)
            + $this->logScale($forks, 2000, 25)
            + $this->logScale($watchers, 500, 15);

        return $this->clamp((int) round($score));
    }

    /**
     * @param  array  $metrics
     * @return int
     */
    protected function usage(array $metrics)
    {
        $total = isset($metrics['downloads_total']) ? (int) $metrics['downloads_total'] : 0;
        $monthly = isset($metrics['downloads_monthly']) ? (int) $metrics['downloads_monthly'] : 0;
        $dependents = isset($metrics['dependents']) ? (int) $metrics['dependents'] : 0;

        // 100M total => 45, 1M => 30, 10k => 15.
        $score = $this->logScale($total, 100000000, 45)
            + $this->logScale($monthly, 3000000, 35)
            + $this->logScale($dependents, 1000, 20);

        return $this->clamp((int) round($score));
    }

    /**
     * @param  array  $metrics
     * @return int
     */
    protected function stability(array $metrics)
    {
        $score = 0;

        $latest = isset($metrics['latest_version']) ? ltrim((string) $metrics['latest_version'], 'vV') : '';

        if ($latest !== '' && version_compare($latest, '1.0.0', '>=')) {
            $score += 40;
        } elseif ($latest !== '') {
            $score += 15; // pre-1.0 but tagged
        }

        $releases = isset($metrics['release_count']) ? (int) $metrics['release_count'] : 0;

        if ($releases >= 50) {
            $score += 35;
        } elseif ($releases >= 20) {
            $score += 28;
        } elseif ($releases >= 10) {
            $score += 20;
        } elseif ($releases >= 3) {
            $score += 12;
        } elseif ($releases >= 1) {
            $score += 5;
        }

        // Package age >= 1 year proves it survived (max 25).
        $ageDays = $this->daysSince(isset($metrics['first_release_at']) ? $metrics['first_release_at'] : null);

        if ($ageDays !== null) {
            if ($ageDays >= 1095) {
                $score += 25;
            } elseif ($ageDays >= 365) {
                $score += 18;
            } elseif ($ageDays >= 90) {
                $score += 10;
            }
        }

        return $this->clamp($score);
    }

    /**
     * @param  array  $metrics
     * @return int
     */
    protected function security(array $metrics)
    {
        if (! empty($metrics['abandoned'])) {
            return 0;
        }

        $score = 100;

        if (! empty($metrics['archived'])) {
            $score -= 50;
        }

        $advisories = isset($metrics['advisory_count']) ? (int) $metrics['advisory_count'] : 0;

        // Known advisories mean the package HAD reported issues; heavy but
        // not fatal penalty — fixed advisories are normal for old, popular packages.
        $score -= min(60, $advisories * 15);

        if (empty($metrics['license'])) {
            $score -= 10;
        }

        return $this->clamp($score);
    }

    /**
     * Logarithmic 0..$max scale that reaches $max at $target.
     *
     * @param  int  $value
     * @param  int  $target
     * @param  int  $max
     * @return float
     */
    protected function logScale($value, $target, $max)
    {
        if ($value <= 0) {
            return 0.0;
        }

        $ratio = log10($value + 1) / log10($target + 1);

        return min((float) $max, $ratio * $max);
    }

    /**
     * @param  string|null  $date
     * @return int|null
     */
    protected function daysSince($date)
    {
        if (empty($date)) {
            return null;
        }

        try {
            $then = new DateTime($date);
        } catch (\Exception $e) {
            return null;
        }

        $diff = (new DateTime())->getTimestamp() - $then->getTimestamp();

        return max(0, (int) floor($diff / 86400));
    }

    /**
     * @param  int|float  $score
     * @return int
     */
    protected function clamp($score)
    {
        return (int) max(0, min(100, $score));
    }
}
