<?php

namespace Elsner\HealthMonitor\Console;

use Elsner\HealthMonitor\Exceptions\PackageNotFoundException;
use Elsner\HealthMonitor\Services\AiVerdict;
use Elsner\HealthMonitor\Services\PackageHealthAnalyzer;
use Elsner\HealthMonitor\Support\HealthReport;
use Illuminate\Console\Command;

class PackageHealthCommand extends Command
{
    /** @var string */
    protected $signature = 'package:health
        {package : The package to check, e.g. spatie/laravel-permission}
        {--laravel= : Laravel version to verify compatibility against, e.g. 10}
        {--ai : Include an AI verdict (requires an Anthropic API key)}
        {--json : Output machine-readable JSON for CI/CD pipelines}
        {--fresh : Bypass the cache and fetch live data}
        {--min-score= : Exit with code 1 when the health score is below this value (CI gate)}';

    /** @var string */
    protected $description = 'Check the health of any PHP/Laravel package before you install it';

    /**
     * @return int
     */
    public function handle(PackageHealthAnalyzer $analyzer, AiVerdict $ai)
    {
        $package = (string) $this->argument('package');

        if (! preg_match('#^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$#i', $package)) {
            $this->error('Invalid package name. Expected "vendor/package", e.g. spatie/laravel-permission.');

            return 1;
        }

        try {
            $report = $analyzer->analyze(
                $package,
                $this->option('laravel'),
                (bool) $this->option('fresh')
            );
        } catch (PackageNotFoundException $e) {
            if ($this->option('json')) {
                $this->line(json_encode(['error' => $e->getMessage()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } else {
                $this->error($e->getMessage());
            }

            return 1;
        } catch (\Exception $e) {
            if ($this->option('json')) {
                $this->line(json_encode(['error' => 'Failed to fetch package data: '.$e->getMessage()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } else {
                $this->error('Failed to fetch package data: '.$e->getMessage());
            }

            return 1;
        }

        if ($this->option('ai')) {
            if ($ai->enabled()) {
                $report->aiVerdict = $ai->verdict($report);
            } elseif (! $this->option('json')) {
                $this->warn('AI verdict skipped: set HEALTH_MONITOR_ANTHROPIC_KEY (or ANTHROPIC_API_KEY) to enable it.');
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->render($report);
        }

        return $this->exitCode($report);
    }

    /**
     * @param  HealthReport  $report
     * @return void
     */
    protected function render(HealthReport $report)
    {
        $statusColor = $this->statusColor($report->overallScore, $report->abandoned);

        $this->blank();
        $this->line('  <options=bold>📦 '.$report->package.'</>'
            .'   <fg='.$statusColor.';options=bold>'.$report->overallScore.'/100</>'
            .' <fg='.$statusColor.'>'.$report->status.'</>');

        if (! empty($report->description)) {
            $this->line('  <fg=gray>'.$report->description.'</>');
        }

        $this->blank();
        $this->line('  <options=bold>5 Dimensions. 1 Health Score.</>');

        $labels = [
            'maintenance' => '🔧 Maintenance',
            'community' => '👥 Community',
            'usage' => '📥 Usage',
            'stability' => '🧱 Stability',
            'security' => '🔒 Security',
        ];

        foreach ($report->scores as $dimension => $score) {
            $label = isset($labels[$dimension]) ? $labels[$dimension] : ucfirst($dimension);
            $this->line('  '.$this->pad($label, 18).$this->bar($score).' '.str_pad($score, 3, ' ', STR_PAD_LEFT).'/100');
        }

        $this->blank();

        $metrics = $report->metrics;
        $rows = [
            ['⬇  Total downloads', number_format((int) $metrics['downloads_total'])],
            ['⬇  Monthly downloads', number_format((int) $metrics['downloads_monthly'])],
            ['⭐ GitHub stars', number_format((int) $metrics['stars'])],
            ['⚠  Open issues', number_format((int) $metrics['open_issues'])],
            ['🏷  Latest version', (string) $metrics['latest_version']],
            ['🕐 Last updated', $this->timeAgo($metrics['last_release_at'])],
        ];

        foreach ($rows as $row) {
            $this->line('  '.$this->pad($row[0], 24).'<options=bold>'.$row[1].'</>');
        }

        if ($report->compatibility !== null) {
            $this->blank();
            $this->renderCompatibility($report);
        }

        if (count($report->advisories) > 0) {
            $this->blank();
            $this->line('  <fg=red;options=bold>🛡  Security advisories ('.count($report->advisories).')</>');

            foreach (array_slice($report->advisories, 0, 5) as $advisory) {
                $cve = ! empty($advisory['cve']) ? ' ['.$advisory['cve'].']' : '';
                $this->line('  <fg=red>• '.$advisory['title'].$cve.'</>');
            }
        }

        $this->blank();
        $this->line('  <fg='.$statusColor.';options=bold>✔ Recommendation</>');
        $this->line('  '.$report->recommendation);

        if ($report->aiVerdict !== null) {
            $this->blank();
            $this->line('  <fg=magenta;options=bold>🤖 AI Verdict</>');

            foreach (explode("\n", wordwrap($report->aiVerdict, 96)) as $line) {
                $this->line('  '.$line);
            }
        }

        if (count($report->alternatives) > 0) {
            $this->blank();
            $this->line('  <fg=yellow;options=bold>💡 Alternatives</> <fg=gray>(similar packages, by usage)</>');

            foreach ($report->alternatives as $alternative) {
                $this->line('  '.$this->pad($alternative['name'], 40).'<fg=gray>'.number_format($alternative['downloads']).' downloads</>');
            }
        }

        $this->blank();
        $this->line('  <fg=cyan;options=bold>🔗 Sources</> <fg=gray>(verify every number yourself)</>');
        $this->line('  Packagist: <fg=cyan>'.$report->sources['packagist'].'</>');

        if (! empty($report->sources['github'])) {
            $this->line('  GitHub:    <fg=cyan>'.$report->sources['github'].'</>');
        }

        $this->blank();
    }

    /**
     * @param  HealthReport  $report
     * @return void
     */
    protected function renderCompatibility(HealthReport $report)
    {
        $compat = $report->compatibility;
        $laravel = $compat['laravel'];

        $this->line('  <fg=cyan;options=bold>🖥  Will it work on Laravel '.$laravel.'?</>');

        if ($compat['latest_compatible'] === true) {
            $this->line('  <fg=green>✔ YES — The latest release ('.$compat['latest_version'].') supports Laravel '.$laravel.'.</>');

            return;
        }

        if ($compat['latest_compatible'] === null) {
            $this->line('  <fg=yellow>~ No explicit Laravel requirement found — the package looks framework-agnostic.</>');

            return;
        }

        $this->line('  <fg=red>✘ NO — The latest release ('.$compat['latest_version'].') does not support Laravel '.$laravel.'.</>');

        if ($compat['compatible_version'] !== null) {
            $this->line('  <fg=yellow>→ Install '.$report->package.':'.$compat['compatible_version'].' instead.</>');
        } else {
            $this->line('  <fg=red>→ No release of this package supports Laravel '.$laravel.'.</>');
        }
    }

    /**
     * @param  int  $score
     * @return string
     */
    protected function bar($score)
    {
        $width = 25;
        $filled = (int) round($score / 100 * $width);

        $color = 'red';

        if ($score >= (int) config('health-monitor.thresholds.healthy', 80)) {
            $color = 'green';
        } elseif ($score >= (int) config('health-monitor.thresholds.caution', 60)) {
            $color = 'yellow';
        }

        return '<fg='.$color.'>'.str_repeat('█', $filled).'</>'
            .'<fg=gray>'.str_repeat('░', $width - $filled).'</>';
    }

    /**
     * @param  int  $score
     * @param  bool  $abandoned
     * @return string
     */
    protected function statusColor($score, $abandoned)
    {
        if ($abandoned) {
            return 'red';
        }

        if ($score >= (int) config('health-monitor.thresholds.healthy', 80)) {
            return 'green';
        }

        if ($score >= (int) config('health-monitor.thresholds.caution', 60)) {
            return 'yellow';
        }

        return 'red';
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

    /**
     * Blank line. Command::newLine() only exists since Laravel 8,
     * and this package supports Laravel 7.
     *
     * @return void
     */
    protected function blank()
    {
        $this->line('');
    }

    /**
     * Multibyte-aware right padding — str_pad() counts bytes and
     * misaligns columns containing emoji.
     *
     * @param  string  $value
     * @param  int  $width
     * @return string
     */
    protected function pad($value, $width)
    {
        $length = function_exists('mb_strwidth')
            ? mb_strwidth($value, 'UTF-8')
            : strlen($value);

        return $value.str_repeat(' ', max(1, $width - $length));
    }

    /**
     * Exit code doubles as a CI/CD gate: --min-score fails the build
     * when the package is below the bar.
     *
     * @param  HealthReport  $report
     * @return int
     */
    protected function exitCode(HealthReport $report)
    {
        $minScore = $this->option('min-score');

        if ($minScore !== null && $minScore !== '' && $report->overallScore < (int) $minScore) {
            if (! $this->option('json')) {
                $this->error('Health score '.$report->overallScore.' is below the required minimum of '.(int) $minScore.'.');
            }

            return 1;
        }

        return 0;
    }
}
