<?php

namespace Elsner\HealthMonitor\Tests;

use Illuminate\Support\Facades\Http;

class PackageHealthCommandTest extends TestCase
{
    protected function fakeApis(array $packagistOverrides = [])
    {
        Http::fake([
            'packagist.org/packages/*' => Http::response($this->packagistPayload($packagistOverrides)),
            'packagist.org/api/security-advisories/*' => Http::response(['advisories' => []]),
            'packagist.org/search.json*' => Http::response([
                'results' => [
                    ['name' => 'other/permission-pkg', 'description' => 'Alt', 'downloads' => 900000],
                    ['name' => 'acme/laravel-demo', 'description' => 'Self', 'downloads' => 5000000],
                    ['name' => 'acme/sibling', 'description' => 'Same vendor', 'downloads' => 100],
                    ['name' => 'third/acl-pkg', 'description' => 'Alt 2', 'downloads' => 50000],
                ],
            ]),
            'api.github.com/*' => Http::response($this->githubPayload()),
            'api.anthropic.com/*' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Healthy package. Safe to install.']],
                'stop_reason' => 'end_turn',
            ]),
        ]);
    }

    public function test_renders_health_report()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo'])
            ->expectsOutputToContain('acme/laravel-demo')
            ->expectsOutputToContain('Recommendation')
            ->assertExitCode(0);
    }

    public function test_json_output_for_ci()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--json' => true])
            ->assertExitCode(0);
    }

    public function test_compatibility_check_pass()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--laravel' => '12'])
            ->expectsOutputToContain('Will it work on Laravel 12?')
            ->assertExitCode(0);
    }

    public function test_compatibility_check_suggests_older_version()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--laravel' => '10'])
            ->expectsOutputToContain('Install acme/laravel-demo:2.5.0 instead.')
            ->assertExitCode(0);
    }

    public function test_unknown_package_fails()
    {
        Http::fake([
            'packagist.org/packages/*' => Http::response(['status' => 'error'], 404),
        ]);

        $this->artisan('package:health', ['package' => 'acme/does-not-exist'])
            ->assertExitCode(1);
    }

    public function test_invalid_package_name_fails()
    {
        $this->artisan('package:health', ['package' => 'not-a-valid-name'])
            ->assertExitCode(1);
    }

    public function test_min_score_gate_fails_build()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--min-score' => '101'])
            ->assertExitCode(1);
    }

    public function test_ai_verdict_included_when_key_present()
    {
        $this->fakeApis();

        config(['health-monitor.ai.api_key' => 'sk-ant-test']);

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--ai' => true])
            ->expectsOutputToContain('AI Verdict')
            ->assertExitCode(0);
    }

    public function test_ai_flag_without_key_warns_but_succeeds()
    {
        $this->fakeApis();

        $this->artisan('package:health', ['package' => 'acme/laravel-demo', '--ai' => true])
            ->assertExitCode(0);
    }

    public function test_abandoned_package_reported()
    {
        $this->fakeApis(['package' => ['abandoned' => 'new-vendor/replacement']]);

        $this->artisan('package:health', ['package' => 'acme/laravel-demo'])
            ->expectsOutputToContain('Abandoned')
            ->assertExitCode(0);
    }
}
