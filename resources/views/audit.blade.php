@extends('health-monitor::layout')

@section('title', 'Project Audit — '.$audit['score'].'/100 — Laravel Health Monitor')

@php
    $summary = $audit['summary'];
    $scan = $audit['scan'];
    $ringColors = ['healthy' => '#22c55e', 'caution' => '#eab308', 'risky' => '#ef4444'];
    $ringColor = $ringColors[$statusLevel];
    $circumference = 2 * M_PI * 56;
    $pill = function ($score) {
        if ($score >= (int) config('health-monitor.thresholds.healthy', 80)) return 'healthy';
        if ($score >= (int) config('health-monitor.thresholds.caution', 60)) return 'caution';
        return 'risky';
    };
@endphp

@section('content')
    <a class="back" href="{{ route('health-monitor.index') }}">← Dashboard</a>

    <div class="card">
        <div class="report-head">
            <div class="pkg">
                <div class="ring" style="width:110px;height:110px;">
                    <svg width="110" height="110" viewBox="0 0 130 130">
                        <circle cx="65" cy="65" r="56" fill="none" stroke="#e2e8f0" stroke-width="11"/>
                        <circle cx="65" cy="65" r="56" fill="none" stroke="{{ $ringColor }}" stroke-width="11"
                                stroke-linecap="round"
                                stroke-dasharray="{{ round($circumference * $audit['score'] / 100, 2) }} {{ round($circumference, 2) }}"/>
                    </svg>
                    <div class="ring-text" style="font-size:24px;">{{ $audit['score'] }}<small>/100</small></div>
                </div>
                <div>
                    <h2 style="font-family:inherit;">🛡 Project Audit</h2>
                    <div class="desc">
                        All {{ $summary['packages_total'] }} installed packages checked against the Packagist
                        security-advisory database · {{ $summary['health_checked'] }} direct requirements health-scored ·
                        {{ $summary['files_scanned'] }} files scanned for malware indicators.
                    </div>
                </div>
            </div>
            <div class="score-badge {{ $statusLevel }}">
                <div class="num">{{ $audit['score'] }}/100</div>
                <div class="label">{{ $audit['status'] }}</div>
            </div>
        </div>
    </div>

    <div class="summary-grid">
        <div class="stat"><div class="n">{{ $summary['packages_total'] }}</div><div class="l">Packages installed</div></div>
        <div class="stat {{ $summary['packages_vulnerable'] > 0 ? 'bad' : 'good' }}"><div class="n">{{ $summary['packages_vulnerable'] }}</div><div class="l">With security advisories</div></div>
        <div class="stat {{ $summary['packages_abandoned'] > 0 ? 'warn' : 'good' }}"><div class="n">{{ $summary['packages_abandoned'] }}</div><div class="l">Abandoned</div></div>
        <div class="stat"><div class="n">{{ $summary['files_scanned'] }}</div><div class="l">Files scanned</div></div>
        <div class="stat {{ $summary['code_critical'] > 0 ? 'bad' : 'good' }}"><div class="n">{{ $summary['code_critical'] }}</div><div class="l">Malware indicators</div></div>
        <div class="stat {{ $summary['code_warnings'] > 0 ? 'warn' : 'good' }}"><div class="n">{{ $summary['code_warnings'] }}</div><div class="l">Code warnings</div></div>
    </div>

    {{-- 1. Vulnerable / abandoned packages --}}
    <div class="card">
        <h2>1 · Installed packages ({{ $summary['packages_total'] }} checked for known vulnerabilities)</h2>

        @if (count($audit['vulnerable']) === 0 && count($audit['abandoned']) === 0)
            <p style="color: var(--green-dark); font-weight: 600; font-size: 14px;">
                ✔ No known security advisories and no abandoned packages in composer.lock.
            </p>
        @else
            @foreach ($audit['vulnerable'] as $package)
                <div class="finding critical">
                    <div class="f-head">
                        <span class="f-title">{{ $package['name'] }} <span style="color:var(--muted);font-weight:400;">{{ $package['version'] }}</span></span>
                        <span class="sev critical">{{ $package['advisories'] }} advisor{{ $package['advisories'] === 1 ? 'y' : 'ies' }}</span>
                    </div>
                    @foreach ($package['advisory_titles'] as $title)
                        <div class="f-advice">• {{ $title }}</div>
                    @endforeach
                    <div class="f-advice" style="margin-top:4px;">
                        <a href="{{ route('health-monitor.check', ['package' => $package['name'], 'laravel' => $laravel]) }}">Full health report →</a>
                    </div>
                </div>
            @endforeach

            @foreach ($audit['abandoned'] as $package)
                <div class="finding warning">
                    <div class="f-head">
                        <span class="f-title">{{ $package['name'] }} <span style="color:var(--muted);font-weight:400;">{{ $package['version'] }}</span></span>
                        <span class="sev warning">abandoned</span>
                    </div>
                    <div class="f-advice">
                        Abandoned by its maintainer.
                        @if (! empty($package['replacement']))
                            Suggested replacement: <strong>{{ $package['replacement'] }}</strong>.
                        @else
                            Look for an actively maintained alternative.
                        @endif
                    </div>
                </div>
            @endforeach
        @endif
    </div>

    {{-- 2. Health of direct requirements --}}
    <div class="card">
        <h2>2 · Health of your direct requirements ({{ $summary['health_checked'] }} scored, worst first)</h2>

        @if ($summary['health_checked'] === 0)
            <p style="color: var(--muted); font-size: 14px;">No direct requirements found to score.</p>
        @else
            <table class="pkg-table">
                <thead>
                <tr><th>Package</th><th>Installed</th><th>Latest</th><th>Health</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($audit['health'] as $package)
                    <tr>
                        <td class="name">{{ $package['name'] }}</td>
                        <td>{{ $package['installed_version'] }}</td>
                        <td>{{ $package['latest_version'] !== null ? $package['latest_version'] : '—' }}</td>
                        <td><span class="score-pill {{ $pill($package['score']) }}">{{ $package['score'] }}/100</span></td>
                        <td class="desc">{{ $package['status'] }}</td>
                        <td><a class="check-link" href="{{ route('health-monitor.check', ['package' => $package['name'], 'laravel' => $laravel]) }}">Details →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        @if ($summary['health_skipped'] > 0)
            <p class="note">{{ $summary['health_skipped'] }} more direct package(s) skipped to respect API rate limits —
                raise <code>health-monitor.audit.max_health_checks</code> (and set a GitHub token) to score them all.</p>
        @endif

        @if (count($audit['health_errors']) > 0)
            <p class="note">Could not score:
                @foreach ($audit['health_errors'] as $error){{ $error['name'] }}@if(!$loop->last), @endif @endforeach
                (private or not on Packagist).</p>
        @endif
    </div>

    {{-- 3. Code / malware scan --}}
    <div class="card">
        <h2>3 · Code scan — malware indicators ({{ $summary['files_scanned'] }} files in {{ implode(', ', $scan['paths']) }})</h2>

        @if (count($scan['findings']) === 0)
            <p style="color: var(--green-dark); font-weight: 600; font-size: 14px;">
                ✔ No malware indicators or dangerous code patterns found.
            </p>
        @else
            @foreach ($scan['findings'] as $finding)
                <div class="finding {{ $finding['severity'] }}">
                    <div class="f-head">
                        <span class="f-title">{{ $finding['title'] }}</span>
                        <span class="sev {{ $finding['severity'] }}">{{ $finding['severity'] }}</span>
                    </div>
                    <div class="f-file">{{ $finding['file'] }}@if($finding['line'] !== null):{{ $finding['line'] }}@endif</div>
                    <div class="f-advice">{{ $finding['advice'] }}</div>
                    @if (! empty($finding['snippet']))
                        <pre>{{ $finding['snippet'] }}</pre>
                    @endif
                </div>
            @endforeach
        @endif

        @if ($scan['truncated'])
            <p class="note">⚠ Scan stopped at the configured file limit — raise <code>health-monitor.audit.scan.max_files</code> for full coverage.</p>
        @endif

        <p class="note">Heuristic scan — findings are leads to review, and a clean result is not a guarantee.
            Suspect a real compromise? Rotate credentials and restore from a known-good deploy.</p>
    </div>

    {{-- 4. Project hygiene --}}
    <div class="card">
        <h2>4 · Project hygiene</h2>
        @foreach ($scan['hygiene'] as $check)
            <div class="hygiene-row">
                <span class="mark {{ $check['ok'] ? 'pass' : 'fail' }}">{{ $check['ok'] ? '✔' : '✘' }}</span>
                <span class="t">{{ $check['title'] }}</span>
                <span class="d">{{ $check['detail'] }}</span>
            </div>
        @endforeach
    </div>

    <p class="note" style="text-align:center;">
        Results are cached for {{ (int) config('health-monitor.cache.ttl', 3600) }}s ·
        <a href="{{ route('health-monitor.audit', ['fresh' => 1, 'laravel' => $laravel]) }}">Re-run with fresh data</a> ·
        <a href="{{ route('health-monitor.audit', ['format' => 'json', 'laravel' => $laravel]) }}">JSON</a>
    </p>
@endsection
