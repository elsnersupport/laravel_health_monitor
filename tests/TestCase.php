<?php

namespace Elsner\HealthMonitor\Tests;

use Elsner\HealthMonitor\HealthMonitorServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [HealthMonitorServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('health-monitor.cache.ttl', 0);
        $app['config']->set('health-monitor.github_token', null);
        $app['config']->set('health-monitor.ai.api_key', null);
    }

    /**
     * Minimal Packagist payload used across tests.
     *
     * @param  array  $overrides
     * @return array
     */
    protected function packagistPayload(array $overrides = [])
    {
        $recent = gmdate('Y-m-d\TH:i:sP', time() - 7 * 86400);
        $old = gmdate('Y-m-d\TH:i:sP', time() - 4 * 365 * 86400);

        $base = [
            'package' => [
                'name' => 'acme/laravel-demo',
                'description' => 'Demo package for tests',
                'repository' => 'https://github.com/acme/laravel-demo',
                'downloads' => ['total' => 5000000, 'monthly' => 250000, 'daily' => 9000],
                'dependents' => 150,
                'suggesters' => 3,
                'github_stars' => 2500,
                'abandoned' => false,
                'versions' => [
                    '3.2.0' => [
                        'version' => '3.2.0',
                        'time' => $recent,
                        'license' => ['MIT'],
                        'keywords' => ['permission', 'acl'],
                        'require' => ['php' => '^8.1', 'illuminate/support' => '^11.0|^12.0'],
                    ],
                    '2.5.0' => [
                        'version' => '2.5.0',
                        'time' => gmdate('Y-m-d\TH:i:sP', time() - 400 * 86400),
                        'license' => ['MIT'],
                        'require' => ['php' => '^8.0', 'illuminate/support' => '^9.0|^10.0'],
                    ],
                    '1.0.0' => [
                        'version' => '1.0.0',
                        'time' => $old,
                        'license' => ['MIT'],
                        'require' => ['php' => '^7.2', 'illuminate/support' => '^7.0|^8.0'],
                    ],
                    'dev-main' => [
                        'version' => 'dev-main',
                        'time' => $recent,
                        'require' => ['illuminate/support' => '^12.0'],
                    ],
                ],
            ],
        ];

        return array_replace_recursive($base, $overrides);
    }

    /**
     * @return array
     */
    protected function githubPayload()
    {
        return [
            'stargazers_count' => 2500,
            'forks_count' => 300,
            'subscribers_count' => 60,
            'open_issues_count' => 12,
            'pushed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3 * 86400),
            'archived' => false,
            'license' => ['spdx_id' => 'MIT'],
        ];
    }
}
