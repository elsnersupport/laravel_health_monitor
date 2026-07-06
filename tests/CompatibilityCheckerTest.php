<?php

namespace Elsner\HealthMonitor\Tests;

use Elsner\HealthMonitor\Services\CompatibilityChecker;

class CompatibilityCheckerTest extends TestCase
{
    /** @var CompatibilityChecker */
    protected $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new CompatibilityChecker();
    }

    public function test_latest_release_supports_requested_laravel()
    {
        $versions = $this->packagistPayload()['package']['versions'];

        $result = $this->checker->check($versions, '12');

        $this->assertSame('12', $result['laravel']);
        $this->assertSame('3.2.0', $result['latest_version']);
        $this->assertTrue($result['latest_compatible']);
        $this->assertSame('3.2.0', $result['compatible_version']);
    }

    public function test_older_release_suggested_when_latest_does_not_support()
    {
        $versions = $this->packagistPayload()['package']['versions'];

        $result = $this->checker->check($versions, '10');

        $this->assertFalse($result['latest_compatible']);
        $this->assertSame('2.5.0', $result['compatible_version']);
    }

    public function test_no_release_supports_very_old_laravel()
    {
        $versions = $this->packagistPayload()['package']['versions'];

        $result = $this->checker->check($versions, '5');

        $this->assertFalse($result['latest_compatible']);
        $this->assertNull($result['compatible_version']);
    }

    public function test_laravel_7_support_detected()
    {
        $versions = $this->packagistPayload()['package']['versions'];

        $result = $this->checker->check($versions, '7');

        $this->assertFalse($result['latest_compatible']);
        $this->assertSame('1.0.0', $result['compatible_version']);
    }

    public function test_framework_agnostic_package_returns_null_compatibility()
    {
        $versions = [
            '1.1.0' => ['version' => '1.1.0', 'require' => ['php' => '>=7.4']],
        ];

        $result = $this->checker->check($versions, '11');

        $this->assertNull($result['latest_compatible']);
        $this->assertSame('1.1.0', $result['compatible_version']);
    }

    public function test_dev_versions_are_ignored()
    {
        $versions = $this->packagistPayload()['package']['versions'];
        $stable = $this->checker->stableVersionsSortedDesc($versions);

        $this->assertArrayNotHasKey('dev-main', $stable);
        $this->assertSame(['3.2.0', '2.5.0', '1.0.0'], array_keys($stable));
    }

    public function test_laravel_version_normalization()
    {
        $this->assertSame('10', $this->checker->normalizeLaravelVersion('10'));
        $this->assertSame('10', $this->checker->normalizeLaravelVersion('10.2'));
        $this->assertSame('10', $this->checker->normalizeLaravelVersion('v10'));
        $this->assertSame('9', $this->checker->normalizeLaravelVersion(' 9.1.4 '));
    }

    public function test_patch_pinned_constraints_still_count()
    {
        // "^10.40" means Laravel 10 support even though 10.0.0 does not satisfy it.
        $this->assertTrue($this->checker->satisfies('^10.40', '10'));
        $this->assertFalse($this->checker->satisfies('^10.40', '11'));
    }
}
