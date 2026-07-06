<?php

namespace Elsner\HealthMonitor\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Static scan of the application's own code for malware indicators
 * and dangerous patterns: obfuscated eval chains, webshell signatures,
 * command execution fed by request input, PHP files planted in
 * upload/storage directories, and basic project hygiene issues.
 *
 * This is a heuristic scanner, not an antivirus: findings are leads
 * to review, and a clean result is not a guarantee.
 */
class CodeScanner
{
    /**
     * Content patterns checked against every PHP file.
     * Order matters: the first matching pattern per line wins, so put
     * the specific (critical) patterns before the generic (warning) ones.
     *
     * @var array<int,array{id:string,severity:string,regex:string,title:string,advice:string}>
     */
    protected $patterns = [
        [
            'id' => 'eval-obfuscated',
            'severity' => 'critical',
            'regex' => '/\beval\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|hex2bin|urldecode)\s*\(/i',
            'title' => 'eval() of decoded/obfuscated payload',
            'advice' => 'Classic malware pattern. Decode the payload to see what it does and remove the file unless you can prove it is legitimate.',
        ],
        [
            'id' => 'eval-request-input',
            'severity' => 'critical',
            'regex' => '/\b(?:eval|assert)\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/i',
            'title' => 'eval()/assert() executing request input',
            'advice' => 'Remote code execution backdoor. Remove immediately and rotate credentials.',
        ],
        [
            'id' => 'exec-request-input',
            'severity' => 'critical',
            'regex' => '/\b(?:system|exec|shell_exec|passthru|popen|proc_open)\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)\b/i',
            'title' => 'Shell command built from request input',
            'advice' => 'Webshell behaviour. Remove immediately and check server logs for abuse.',
        ],
        [
            'id' => 'dynamic-call-request-input',
            'severity' => 'critical',
            'regex' => '/\$_(?:GET|POST|REQUEST|COOKIE)\s*\[[^\]]*\]\s*\(/',
            'title' => 'Request input used as a function name',
            'advice' => 'Lets an attacker call any PHP function. Remove immediately.',
        ],
        [
            'id' => 'include-request-input',
            'severity' => 'critical',
            'regex' => '/\b(?:include|require)(?:_once)?\s*\(?\s*[^;)]*\$_(?:GET|POST|REQUEST|COOKIE)\b/i',
            'title' => 'include/require path built from request input',
            'advice' => 'Local/remote file inclusion vulnerability. Whitelist the allowed files instead.',
        ],
        [
            'id' => 'include-remote-url',
            'severity' => 'critical',
            'regex' => '/\b(?:include|require)(?:_once)?\s*\(?\s*[\'"]https?:\/\//i',
            'title' => 'include/require of a remote URL',
            'advice' => 'Executes code fetched from another server. Remove it.',
        ],
        [
            'id' => 'unserialize-request-input',
            'severity' => 'critical',
            'regex' => '/\bunserialize\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)\b/i',
            'title' => 'unserialize() of request input',
            'advice' => 'PHP object injection. Use json_decode() or validate/sign the payload.',
        ],
        [
            'id' => 'extract-request-input',
            'severity' => 'critical',
            'regex' => '/\bextract\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)\b/i',
            'title' => 'extract() of request input',
            'advice' => 'Lets an attacker overwrite any variable. Read the specific keys you need instead.',
        ],
        [
            'id' => 'preg-replace-eval',
            'severity' => 'critical',
            'regex' => '/\bpreg_replace\s*\(\s*[\'"][^\'"]*[\'"]*\/[a-df-z]*e[a-z]*[\'"]/i',
            'title' => 'preg_replace() with /e (eval) modifier',
            'advice' => 'The /e modifier evaluates the replacement as PHP. Use preg_replace_callback().',
        ],
        [
            'id' => 'create-function',
            'severity' => 'critical',
            'regex' => '/\bcreate_function\s*\(/i',
            'title' => 'create_function() usage',
            'advice' => 'Removed in PHP 8 and equivalent to eval(). Frequently used by malware droppers. Use closures.',
        ],
        [
            'id' => 'hex-obfuscation',
            'severity' => 'critical',
            'regex' => '/(?:\\\\x[0-9a-fA-F]{2}){12,}/',
            'title' => 'Heavily hex-obfuscated string',
            'advice' => 'Long \x-escaped strings usually hide function names or payloads. Decode and review.',
        ],
        [
            'id' => 'long-base64-blob',
            'severity' => 'warning',
            'regex' => '/[\'"][A-Za-z0-9+\/]{400,}={0,2}[\'"]/',
            'title' => 'Very long base64-looking string literal',
            'advice' => 'Could be an embedded payload (or just an asset). Decode it and confirm what it contains.',
        ],
        [
            'id' => 'eval-any',
            'severity' => 'warning',
            'regex' => '/(?<![>:\w$])eval\s*\(/i',
            'title' => 'eval() usage',
            'advice' => 'Avoid eval() entirely; almost every use has a safer alternative.',
        ],
        [
            'id' => 'shell-exec-any',
            'severity' => 'warning',
            'regex' => '/(?<![>:\w$])(?:shell_exec|passthru|proc_open|popen)\s*\(/i',
            'title' => 'Shell execution function',
            'advice' => 'Legitimate in some CLI tooling — verify the command cannot contain user input.',
        ],
        [
            'id' => 'base64-decode-any',
            'severity' => 'info',
            'regex' => '/(?<![>:\w$])base64_decode\s*\(/i',
            'title' => 'base64_decode() usage',
            'advice' => 'Fine on its own, but a common building block of obfuscated payloads. Confirm the source of the data.',
        ],
    ];

    /**
     * Filenames of well-known webshells.
     *
     * @var string
     */
    protected $webshellNames = '/(?:^|[^a-z0-9])(c99|r57|b374k|wso|weevely|alfa[\s_-]?shell|indoxploit)/i';

    /**
     * Run the scan.
     *
     * @param  string|null  $basePath  defaults to the application base path
     * @return array{findings:array,hygiene:array,files_scanned:int,truncated:bool,paths:array}
     */
    public function scan($basePath = null)
    {
        $basePath = rtrim($basePath !== null ? $basePath : $this->basePath(), '/');

        $paths = (array) config('health-monitor.audit.scan.paths', [
            'app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'public', 'storage/app',
        ]);
        $exclude = (array) config('health-monitor.audit.scan.exclude', [
            'vendor', 'node_modules', 'storage/framework', 'bootstrap/cache',
        ]);
        $maxFiles = (int) config('health-monitor.audit.scan.max_files', 5000);
        $maxSize = (int) config('health-monitor.audit.scan.max_file_size', 1048576);

        $findings = [];
        $scanned = 0;
        $truncated = false;

        foreach ($paths as $path) {
            $dir = $basePath.'/'.trim($path, '/');

            if (! is_dir($dir)) {
                continue;
            }

            foreach ($this->files($dir) as $file) {
                $relative = ltrim(str_replace($basePath, '', $file), '/');

                if ($this->excluded($relative, $exclude)) {
                    continue;
                }

                if ($scanned >= $maxFiles) {
                    $truncated = true;
                    break 2;
                }

                $scanned++;

                foreach ($this->checkFile($file, $relative, $maxSize) as $finding) {
                    $findings[] = $finding;
                }
            }
        }

        usort($findings, function ($a, $b) {
            $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];

            if ($rank[$a['severity']] !== $rank[$b['severity']]) {
                return $rank[$a['severity']] - $rank[$b['severity']];
            }

            return strcmp($a['file'], $b['file']);
        });

        return [
            'findings' => $findings,
            'hygiene' => $this->hygiene($basePath),
            'files_scanned' => $scanned,
            'truncated' => $truncated,
            'paths' => $paths,
        ];
    }

    /**
     * @param  string  $file  absolute path
     * @param  string  $relative
     * @param  int  $maxSize
     * @return array
     */
    protected function checkFile($file, $relative, $maxSize)
    {
        $findings = [];
        $name = basename($file);
        $isPhp = (bool) preg_match('/\.(php|phtml|php[3457]|inc)$/i', $name);

        if (preg_match($this->webshellNames, $name)) {
            $findings[] = $this->finding('webshell-name', 'critical', $relative, null, 'Known webshell filename', 'The filename matches a well-known webshell. Inspect and remove.', $name);
        }

        // PHP disguised behind an image/document extension, e.g. avatar.jpg.php
        if ($isPhp && preg_match('/\.(jpe?g|png|gif|bmp|svg|pdf|txt|ico)\.(php|phtml|php[3457])$/i', $name)) {
            $findings[] = $this->finding('double-extension', 'critical', $relative, null, 'PHP file with a double extension', 'Typical of a malicious upload that bypassed extension checks. Remove it.', $name);
        }

        // PHP where PHP should never live.
        if ($isPhp && preg_match('#^storage/#', $relative)) {
            $findings[] = $this->finding('php-in-storage', 'critical', $relative, null, 'PHP file inside storage/', 'storage/ holds uploads and caches — a PHP file here is a common malware drop. Remove it.', $name);
        } elseif ($isPhp && preg_match('#^public/#', $relative) && $relative !== 'public/index.php') {
            $findings[] = $this->finding('php-in-public', 'warning', $relative, null, 'PHP file in the public web root', 'Only public/index.php should normally be there. Anything else is directly executable by anyone.', $name);
        }

        if (! $isPhp) {
            return $findings;
        }

        $size = @filesize($file);

        if ($size === false || $size === 0 || $size > $maxSize) {
            return $findings;
        }

        $content = @file_get_contents($file);

        if ($content === false) {
            return $findings;
        }

        $lines = preg_split('/\r\n|\r|\n/', $content);

        foreach ($lines as $number => $line) {
            foreach ($this->patterns as $pattern) {
                if (! preg_match($pattern['regex'], $line)) {
                    continue;
                }

                $findings[] = $this->finding(
                    $pattern['id'],
                    $pattern['severity'],
                    $relative,
                    $number + 1,
                    $pattern['title'],
                    $pattern['advice'],
                    trim(mb_substr(trim($line), 0, 160))
                );

                break; // one finding per line — the most severe pattern wins
            }
        }

        return $findings;
    }

    /**
     * @return array list of hygiene checks: ['severity','title','detail','ok']
     */
    protected function hygiene($basePath)
    {
        $checks = [];

        $debug = (bool) config('app.debug', false);
        $env = (string) config('app.env', 'production');
        $debugRisky = $debug && $env !== 'local' && $env !== 'testing';

        $checks[] = [
            'ok' => ! $debugRisky,
            'severity' => 'warning',
            'title' => 'Debug mode',
            'detail' => $debugRisky
                ? 'APP_DEBUG is true while APP_ENV is "'.$env.'" — stack traces leak secrets. Set APP_DEBUG=false outside local.'
                : 'APP_DEBUG='.($debug ? 'true' : 'false').' with APP_ENV='.$env.'.',
        ];

        $checks[] = [
            'ok' => (string) config('app.key', '') !== '',
            'severity' => 'critical',
            'title' => 'Application key',
            'detail' => (string) config('app.key', '') !== ''
                ? 'APP_KEY is set.'
                : 'APP_KEY is empty — sessions and encrypted data are not secure. Run php artisan key:generate.',
        ];

        $checks[] = [
            'ok' => ! is_file($basePath.'/public/.env'),
            'severity' => 'critical',
            'title' => '.env not exposed',
            'detail' => is_file($basePath.'/public/.env')
                ? 'public/.env exists — your secrets are downloadable by anyone. Delete it now and rotate every credential.'
                : 'No .env file inside the public web root.',
        ];

        $checks[] = [
            'ok' => ! is_dir($basePath.'/public/.git'),
            'severity' => 'critical',
            'title' => '.git not exposed',
            'detail' => is_dir($basePath.'/public/.git')
                ? 'public/.git exists — your full source history is downloadable. Remove it and block dotfiles in the web server config.'
                : 'No .git directory inside the public web root.',
        ];

        $checks[] = [
            'ok' => is_file($basePath.'/composer.lock'),
            'severity' => 'warning',
            'title' => 'composer.lock present',
            'detail' => is_file($basePath.'/composer.lock')
                ? 'composer.lock found — installed versions are pinned and auditable.'
                : 'No composer.lock — installed package versions cannot be audited reliably.',
        ];

        return $checks;
    }

    /**
     * @return \Generator<string>
     */
    protected function files($dir)
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS | RecursiveDirectoryIterator::FOLLOW_SYMLINKS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD // skip unreadable dirs
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                yield $file->getPathname();
            }
        }
    }

    /**
     * @param  string  $relative
     * @param  array  $exclude
     * @return bool
     */
    protected function excluded($relative, array $exclude)
    {
        foreach ($exclude as $prefix) {
            $prefix = trim($prefix, '/');

            if ($prefix !== '' && strpos($relative.'/', $prefix.'/') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array
     */
    protected function finding($id, $severity, $file, $line, $title, $advice, $snippet)
    {
        return [
            'id' => $id,
            'severity' => $severity,
            'file' => $file,
            'line' => $line,
            'title' => $title,
            'advice' => $advice,
            'snippet' => $snippet,
        ];
    }

    /**
     * base_path() helper does not exist in some testbench/Lumen setups.
     *
     * @return string
     */
    protected function basePath()
    {
        if (function_exists('base_path')) {
            return base_path();
        }

        return getcwd();
    }
}
