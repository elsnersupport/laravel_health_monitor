<?php

namespace Elsner\HealthMonitor\Services;

/**
 * Reads the host application's composer.lock / composer.json so the
 * web dashboard can list every package installed in the project.
 */
class InstalledPackages
{
    /**
     * All installed packages from composer.lock, sorted by name.
     *
     * @return array<int,array{name:string,version:string,description:string|null,dev:bool,direct:bool}>
     */
    public function all()
    {
        $lock = $this->readJson($this->basePath('composer.lock'));

        if ($lock === null) {
            return [];
        }

        $direct = $this->directRequirements();
        $packages = [];

        foreach (['packages' => false, 'packages-dev' => true] as $section => $dev) {
            if (empty($lock[$section]) || ! is_array($lock[$section])) {
                continue;
            }

            foreach ($lock[$section] as $package) {
                if (empty($package['name']) || strpos($package['name'], '/') === false) {
                    continue;
                }

                $packages[] = [
                    'name' => $package['name'],
                    'version' => isset($package['version']) ? $package['version'] : 'unknown',
                    'description' => isset($package['description']) ? $package['description'] : null,
                    'dev' => $dev,
                    'direct' => isset($direct[strtolower($package['name'])]),
                    'abandoned' => ! empty($package['abandoned']),
                    'replacement' => isset($package['abandoned']) && is_string($package['abandoned'])
                        ? $package['abandoned']
                        : null,
                    // Path/local repositories are not on Packagist — no
                    // remote health data exists for them.
                    'local' => (isset($package['dist']['type']) && $package['dist']['type'] === 'path')
                        || (isset($package['source']['type']) && $package['source']['type'] === 'path'),
                ];
            }
        }

        usort($packages, function ($a, $b) {
            // Direct requirements first — those are the ones the user chose.
            if ($a['direct'] !== $b['direct']) {
                return $a['direct'] ? -1 : 1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $packages;
    }

    /**
     * Package names required directly in the app's composer.json.
     *
     * @return array<string,bool>
     */
    protected function directRequirements()
    {
        $composer = $this->readJson($this->basePath('composer.json'));

        if ($composer === null) {
            return [];
        }

        $direct = [];

        foreach (['require', 'require-dev'] as $section) {
            if (empty($composer[$section]) || ! is_array($composer[$section])) {
                continue;
            }

            foreach (array_keys($composer[$section]) as $name) {
                if (strpos($name, '/') !== false) {
                    $direct[strtolower($name)] = true;
                }
            }
        }

        return $direct;
    }

    /**
     * @param  string  $path
     * @return array|null
     */
    protected function readJson($path)
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /**
     * base_path() helper does not exist in some testbench/Lumen setups.
     *
     * @param  string  $file
     * @return string
     */
    protected function basePath($file)
    {
        if (function_exists('base_path')) {
            return base_path($file);
        }

        return getcwd().DIRECTORY_SEPARATOR.$file;
    }
}
