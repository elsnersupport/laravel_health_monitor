<?php

namespace Elsner\HealthMonitor;

use Elsner\HealthMonitor\Console\PackageHealthCommand;
use Elsner\HealthMonitor\Services\AiVerdict;
use Elsner\HealthMonitor\Services\AlternativesFinder;
use Elsner\HealthMonitor\Services\CodeScanner;
use Elsner\HealthMonitor\Services\CompatibilityChecker;
use Elsner\HealthMonitor\Services\GitHubClient;
use Elsner\HealthMonitor\Services\HealthScoreCalculator;
use Elsner\HealthMonitor\Services\InstalledPackages;
use Elsner\HealthMonitor\Services\PackageHealthAnalyzer;
use Elsner\HealthMonitor\Services\PackagistClient;
use Elsner\HealthMonitor\Services\ProjectAuditor;
use Illuminate\Support\ServiceProvider;

class HealthMonitorServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/health-monitor.php', 'health-monitor');

        $this->app->singleton(PackagistClient::class);
        $this->app->singleton(GitHubClient::class);
        $this->app->singleton(CompatibilityChecker::class);
        $this->app->singleton(HealthScoreCalculator::class);
        $this->app->singleton(AlternativesFinder::class);
        $this->app->singleton(AiVerdict::class);
        $this->app->singleton(InstalledPackages::class);
        $this->app->singleton(CodeScanner::class);

        $this->app->singleton(ProjectAuditor::class, function ($app) {
            return new ProjectAuditor(
                $app->make(InstalledPackages::class),
                $app->make(PackagistClient::class),
                $app->make(PackageHealthAnalyzer::class),
                $app->make(CodeScanner::class)
            );
        });

        $this->app->singleton(PackageHealthAnalyzer::class, function ($app) {
            return new PackageHealthAnalyzer(
                $app->make(PackagistClient::class),
                $app->make(GitHubClient::class),
                $app->make(CompatibilityChecker::class),
                $app->make(HealthScoreCalculator::class),
                $app->make(AlternativesFinder::class)
            );
        });
    }

    public function boot()
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'health-monitor');

        if (config('health-monitor.web.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/health-monitor.php' => $this->configPath('health-monitor.php'),
            ], 'health-monitor-config');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->resourcePath('views/vendor/health-monitor'),
            ], 'health-monitor-views');

            $this->commands([
                PackageHealthCommand::class,
            ]);
        }
    }

    /**
     * config_path() helper does not exist in some testbench/Lumen setups.
     *
     * @param  string  $file
     * @return string
     */
    protected function configPath($file)
    {
        if (function_exists('config_path')) {
            return config_path($file);
        }

        return $this->app->basePath('config/'.$file);
    }

    /**
     * resource_path() helper does not exist in some testbench/Lumen setups.
     *
     * @param  string  $path
     * @return string
     */
    protected function resourcePath($path)
    {
        if (function_exists('resource_path')) {
            return resource_path($path);
        }

        return $this->app->basePath('resources/'.$path);
    }
}
