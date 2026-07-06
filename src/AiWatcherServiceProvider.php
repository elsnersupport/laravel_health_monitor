<?php

namespace Elsner\AiWatcher;

use Elsner\AiWatcher\Console\PackageHealthCommand;
use Elsner\AiWatcher\Services\AiVerdict;
use Elsner\AiWatcher\Services\AlternativesFinder;
use Elsner\AiWatcher\Services\CodeScanner;
use Elsner\AiWatcher\Services\CompatibilityChecker;
use Elsner\AiWatcher\Services\GitHubClient;
use Elsner\AiWatcher\Services\HealthScoreCalculator;
use Elsner\AiWatcher\Services\InstalledPackages;
use Elsner\AiWatcher\Services\PackageHealthAnalyzer;
use Elsner\AiWatcher\Services\PackagistClient;
use Elsner\AiWatcher\Services\ProjectAuditor;
use Illuminate\Support\ServiceProvider;

class AiWatcherServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ai-watcher.php', 'ai-watcher');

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
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ai-watcher');

        if (config('ai-watcher.web.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/ai-watcher.php' => $this->configPath('ai-watcher.php'),
            ], 'ai-watcher-config');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->resourcePath('views/vendor/ai-watcher'),
            ], 'ai-watcher-views');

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
