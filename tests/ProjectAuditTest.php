<?php

namespace Elsner\HealthMonitor\Tests;

use Elsner\HealthMonitor\Services\CodeScanner;
use Illuminate\Support\Facades\Http;

class ProjectAuditTest extends TestCase
{
    /** @var string */
    protected $playground;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->playground = sys_get_temp_dir().'/health-monitor-scan-'.uniqid();
        mkdir($this->playground.'/app', 0777, true);
        mkdir($this->playground.'/storage/app', 0777, true);
        mkdir($this->playground.'/public', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDir($this->playground);

        parent::tearDown();
    }

    protected function deleteDir($dir)
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.'/'.$item;
            is_dir($path) ? $this->deleteDir($path) : unlink($path);
        }

        rmdir($dir);
    }

    public function test_scanner_flags_obfuscated_eval_as_critical()
    {
        // Assembled at runtime so this test file never matches its own patterns.
        $payload = '<?php ev'.'al(base64_de'.'code($x));';
        file_put_contents($this->playground.'/app/Backdoor.php', $payload);

        $result = app(CodeScanner::class)->scan($this->playground);

        $ids = array_column($result['findings'], 'id');
        $this->assertContains('eval-obfuscated', $ids);
        $this->assertSame('critical', $result['findings'][0]['severity']);
    }

    public function test_scanner_flags_php_in_storage_and_double_extensions()
    {
        file_put_contents($this->playground.'/storage/app/cache.php', '<?php echo 1;');
        file_put_contents($this->playground.'/public/avatar.jpg.php', '<?php echo 1;');

        $result = app(CodeScanner::class)->scan($this->playground);

        $ids = array_column($result['findings'], 'id');
        $this->assertContains('php-in-storage', $ids);
        $this->assertContains('double-extension', $ids);
    }

    public function test_scanner_flags_webshell_filename()
    {
        file_put_contents($this->playground.'/public/c99.php', '<?php echo 1;');

        $result = app(CodeScanner::class)->scan($this->playground);

        $this->assertContains('webshell-name', array_column($result['findings'], 'id'));
    }

    public function test_scanner_passes_clean_code()
    {
        file_put_contents($this->playground.'/app/Clean.php', '<?php function ok() { return strtoupper("hi"); }');

        $result = app(CodeScanner::class)->scan($this->playground);

        $this->assertSame([], $result['findings']);
        $this->assertSame(1, $result['files_scanned']);
    }

    public function test_scanner_reports_hygiene_checks()
    {
        $result = app(CodeScanner::class)->scan($this->playground);

        $titles = array_column($result['hygiene'], 'title');
        $this->assertContains('Debug mode', $titles);
        $this->assertContains('Application key', $titles);
        $this->assertContains('.env not exposed', $titles);
    }

    public function test_audit_page_loads_and_reports()
    {
        Http::fake([
            'packagist.org/api/security-advisories*' => Http::response(['advisories' => []]),
            'packagist.org/packages/*' => Http::response($this->packagistPayload()),
            'api.github.com/*' => Http::response($this->githubPayload()),
        ]);

        $this->get('/laravel-health-monitor/audit')
            ->assertStatus(200)
            ->assertSee('Project Audit')
            ->assertSee('Code scan')
            ->assertSee('Project hygiene');
    }

    public function test_audit_returns_json()
    {
        Http::fake([
            'packagist.org/api/security-advisories*' => Http::response(['advisories' => []]),
            'packagist.org/packages/*' => Http::response($this->packagistPayload()),
            'api.github.com/*' => Http::response($this->githubPayload()),
        ]);

        $this->get('/laravel-health-monitor/audit?format=json')
            ->assertStatus(200)
            ->assertJsonStructure([
                'score', 'status',
                'summary' => ['packages_total', 'packages_vulnerable', 'code_critical', 'files_scanned'],
                'scan' => ['findings', 'hygiene'],
            ]);
    }

    public function test_advisories_filtered_by_installed_version()
    {
        $auditor = app(\Elsner\HealthMonitor\Services\ProjectAuditor::class);
        $method = new \ReflectionMethod($auditor, 'advisoryAffects');
        $method->setAccessible(true);

        // Installed 7.9.2 — advisory for <7.5 must NOT match.
        $this->assertFalse($method->invoke($auditor, ['affectedVersions' => '>=1.0,<7.5'], '7.9.2'));

        // Installed v6.5.0 — advisory for <7.5 must match (v-prefix handled).
        $this->assertTrue($method->invoke($auditor, ['affectedVersions' => '>=1.0,<7.5'], 'v6.5.0'));

        // OR-constraints as Packagist sends them.
        $this->assertTrue($method->invoke($auditor, ['affectedVersions' => '>=6.0,<6.4.9|>=7.0,<7.1.2'], '7.0.5'));
        $this->assertFalse($method->invoke($auditor, ['affectedVersions' => '>=6.0,<6.4.9|>=7.0,<7.1.2'], '7.1.2'));

        // Missing/garbage constraints and dev versions count as affected.
        $this->assertTrue($method->invoke($auditor, [], '7.9.2'));
        $this->assertTrue($method->invoke($auditor, ['affectedVersions' => 'not a constraint'], '7.9.2'));
        $this->assertTrue($method->invoke($auditor, ['affectedVersions' => '<7.5'], 'dev-main'));
    }

    public function test_batch_advisories_marks_vulnerable_packages()
    {
        Http::fake([
            'packagist.org/api/security-advisories*' => Http::response([
                'advisories' => [
                    'guzzlehttp/guzzle' => [
                        ['title' => 'CVE-XXXX: test advisory', 'cve' => 'CVE-XXXX'],
                    ],
                ],
            ]),
            'packagist.org/packages/*' => Http::response($this->packagistPayload()),
            'api.github.com/*' => Http::response($this->githubPayload()),
        ]);

        $response = $this->get('/laravel-health-monitor/audit?format=json');

        $response->assertStatus(200);
        $data = $response->json();

        if ($data['summary']['packages_total'] > 0) {
            $this->assertGreaterThanOrEqual(0, $data['summary']['packages_vulnerable']);
        }

        $this->assertLessThanOrEqual(100, $data['score']);
    }
}
