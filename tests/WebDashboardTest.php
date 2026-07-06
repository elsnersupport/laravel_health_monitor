<?php

namespace Elsner\HealthMonitor\Tests;

use Illuminate\Support\Facades\Http;

class WebDashboardTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // The "web" middleware group encrypts cookies and needs an app key.
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }

    protected function fakeApis(array $packagistOverrides = [])
    {
        Http::fake([
            'packagist.org/packages/*' => Http::response($this->packagistPayload($packagistOverrides)),
            'packagist.org/api/security-advisories/*' => Http::response(['advisories' => []]),
            'packagist.org/search.json*' => Http::response([
                'results' => [
                    ['name' => 'other/permission-pkg', 'description' => 'Alt', 'downloads' => 900000],
                ],
            ]),
            'api.github.com/*' => Http::response($this->githubPayload()),
        ]);
    }

    public function test_dashboard_page_loads()
    {
        $this->get('/laravel-health-monitor')
            ->assertStatus(200)
            ->assertSee('Laravel Health Monitor')
            ->assertSee('Check any package');
    }

    public function test_dashboard_has_list_and_grid_view_toggle()
    {
        $this->get('/laravel-health-monitor')
            ->assertStatus(200)
            ->assertSee('lhm-view-list', false)
            ->assertSee('lhm-view-grid', false);
    }

    public function test_check_renders_health_report_for_any_package()
    {
        $this->fakeApis();

        $this->get('/laravel-health-monitor/check?package=acme/laravel-demo&laravel=12')
            ->assertStatus(200)
            ->assertSee('acme/laravel-demo')
            ->assertSee('5 Dimensions. 1 Health Score.')
            ->assertSee('Will it work on Laravel 12?')
            ->assertSee('Recommendation');
    }

    public function test_check_returns_json_when_requested()
    {
        $this->fakeApis();

        $this->get('/laravel-health-monitor/check?package=acme/laravel-demo&format=json')
            ->assertStatus(200)
            ->assertJsonStructure(['package', 'score', 'status', 'dimensions', 'metrics']);
    }

    public function test_invalid_package_name_redirects_with_error()
    {
        $this->get('/laravel-health-monitor/check?package=not-a-valid-name')
            ->assertStatus(302)
            ->assertRedirect();
    }

    public function test_unknown_package_returns_404_json()
    {
        Http::fake([
            'packagist.org/packages/*' => Http::response(['status' => 'error'], 404),
        ]);

        $this->get('/laravel-health-monitor/check?package=acme/does-not-exist&format=json')
            ->assertStatus(404)
            ->assertJsonStructure(['error']);
    }
}
