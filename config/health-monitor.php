<?php

return [

    /*
    |--------------------------------------------------------------------------
    | GitHub Token (optional)
    |--------------------------------------------------------------------------
    |
    | Without a token GitHub allows 60 unauthenticated API requests per hour.
    | Provide a personal access token (no scopes needed for public repos)
    | to raise the limit to 5000 requests per hour.
    |
    */

    'github_token' => env('HEALTH_MONITOR_GITHUB_TOKEN', env('GITHUB_TOKEN')),

    /*
    |--------------------------------------------------------------------------
    | AI Verdict (optional)
    |--------------------------------------------------------------------------
    |
    | When an Anthropic API key is set and the command is run with --ai,
    | the collected metrics are sent to Claude for a short human verdict.
    | No API key is required for any other feature of this package.
    |
    */

    'ai' => [
        'api_key' => env('HEALTH_MONITOR_ANTHROPIC_KEY', env('ANTHROPIC_API_KEY')),
        'model' => env('HEALTH_MONITOR_AI_MODEL', 'claude-opus-4-8'),
        'max_tokens' => 1024,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    */

    'http' => [
        'timeout' => env('HEALTH_MONITOR_HTTP_TIMEOUT', 15),
        'retries' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Packagist / GitHub responses are cached to keep repeated checks fast
    | and to stay inside API rate limits. Set ttl to 0 to disable caching.
    | The --fresh flag always bypasses the cache.
    |
    */

    'cache' => [
        'ttl' => env('HEALTH_MONITOR_CACHE_TTL', 3600), // seconds
        'prefix' => 'health-monitor',
    ],

    /*
    |--------------------------------------------------------------------------
    | Scoring thresholds
    |--------------------------------------------------------------------------
    |
    | Overall score >= healthy  => "Active / Safe"
    | Overall score >= caution  => "Aging / Caution"
    | Anything below            => "Risky / Avoid"
    |
    */

    'thresholds' => [
        'healthy' => 80,
        'caution' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Alternatives
    |--------------------------------------------------------------------------
    */

    'alternatives' => [
        'limit' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Web Dashboard
    |--------------------------------------------------------------------------
    |
    | When enabled, the package registers a browser dashboard where you can
    | check the health of any package and see every package installed in
    | this application. Visit /laravel-health-monitor (configurable below).
    |
    | Add auth middleware (e.g. ['web', 'auth']) to restrict access.
    |
    */

    'web' => [
        'enabled' => env('HEALTH_MONITOR_WEB_ENABLED', true),
        'path' => env('HEALTH_MONITOR_WEB_PATH', 'laravel-health-monitor'),
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Audit
    |--------------------------------------------------------------------------
    |
    | The /laravel-health-monitor/audit page checks every installed package
    | against the Packagist security-advisory database, gives your direct
    | requirements a full health score, and scans your application code
    | for malware indicators.
    |
    | max_health_checks caps how many direct packages get the full
    | Packagist + GitHub health analysis per audit (GitHub allows only
    | 60 unauthenticated requests/hour — set a token to raise it).
    |
    | scan.paths are scanned relative to the application base path;
    | scan.exclude prefixes are skipped.
    |
    */

    'audit' => [
        'max_health_checks' => env('HEALTH_MONITOR_AUDIT_HEALTH_CHECKS', 25),

        'scan' => [
            'paths' => [
                'app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'public', 'storage/app',
            ],
            'exclude' => [
                'vendor', 'node_modules', 'storage/framework', 'bootstrap/cache',
            ],
            'max_files' => 5000,
            'max_file_size' => 1048576, // 1 MB
        ],
    ],
];
