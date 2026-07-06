@extends('health-monitor::layout')

@section('title', $report->package.' — '.$report->overallScore.'/100 — Laravel Health Monitor')

@php
    $dimensions = [
        'maintenance' => ['label' => '🔧 Maintenance', 'color' => 'var(--blue)'],
        'community' => ['label' => '👥 Community', 'color' => 'var(--green)'],
        'usage' => ['label' => '📥 Usage', 'color' => 'var(--orange)'],
        'stability' => ['label' => '🧱 Stability', 'color' => 'var(--purple)'],
        'security' => ['label' => '🔒 Security', 'color' => 'var(--red)'],
    ];
    $ringColors = ['healthy' => '#22c55e', 'caution' => '#eab308', 'risky' => '#ef4444'];
    $ringColor = $ringColors[$statusLevel];
    $circumference = 2 * M_PI * 56;
    $metrics = $report->metrics;
    $compat = $report->compatibility;
@endphp

@section('content')
    <a class="back" href="{{ route('health-monitor.index') }}">← All packages</a>

    <div class="card">
        <div class="report-head">
            <div class="pkg">
                <div class="pkg-icon">📦</div>
                <div>
                    <h2>{{ $report->package }}</h2>
                    @if (! empty($report->description))
                        <div class="desc">{{ $report->description }}</div>
                    @endif
                </div>
            </div>
            <div class="score-badge {{ $statusLevel }}">
                <div class="num">{{ $report->overallScore }}/100</div>
                <div class="label">{{ $report->status }}</div>
            </div>
        </div>
    </div>

    <div class="report-grid">
        <div class="card">
            <h2>5 Dimensions. 1 Health Score.</h2>

            @foreach ($report->scores as $dimension => $score)
                @php $meta = isset($dimensions[$dimension]) ? $dimensions[$dimension] : ['label' => ucfirst($dimension), 'color' => 'var(--blue)']; @endphp
                <div class="dim-row">
                    <span class="dim-label">{{ $meta['label'] }}</span>
                    <span class="bar"><span style="width: {{ max(2, (int) $score) }}%; background: {{ $meta['color'] }};"></span></span>
                    <span class="dim-score">{{ $score }}/100</span>
                </div>
            @endforeach

            <div class="overall">
                <div class="ring">
                    <svg width="130" height="130" viewBox="0 0 130 130">
                        <circle cx="65" cy="65" r="56" fill="none" stroke="#e2e8f0" stroke-width="11"/>
                        <circle cx="65" cy="65" r="56" fill="none" stroke="{{ $ringColor }}" stroke-width="11"
                                stroke-linecap="round"
                                stroke-dasharray="{{ round($circumference * $report->overallScore / 100, 2) }} {{ round($circumference, 2) }}"/>
                    </svg>
                    <div class="ring-text">{{ $report->overallScore }}<small>/100</small></div>
                </div>
                <div class="verdict">
                    <div class="status {{ $statusLevel }}" style="background: none; border: 0; padding: 0;">{{ $report->status }}</div>
                    <p>{{ $report->recommendation }}</p>
                </div>
            </div>
        </div>

        <div class="dark-panel">
            <div class="metric"><span class="k">⬇ Total downloads</span><span class="v">{{ number_format((int) $metrics['downloads_total']) }}</span></div>
            <div class="metric"><span class="k">⬇ Monthly downloads</span><span class="v">{{ number_format((int) $metrics['downloads_monthly']) }}</span></div>
            <div class="metric"><span class="k">⭐ GitHub stars</span><span class="v">{{ number_format((int) $metrics['stars']) }}</span></div>
            <div class="metric"><span class="k">⚠ Open issues</span><span class="v">{{ number_format((int) $metrics['open_issues']) }}</span></div>
            <div class="metric"><span class="k">🏷 Latest version</span><span class="v">{{ $metrics['latest_version'] !== null ? $metrics['latest_version'] : 'unknown' }}</span></div>
            <div class="metric"><span class="k">🕐 Last updated</span><span class="v">{{ $lastUpdated }}</span></div>
            @if (! empty($metrics['license']))
                <div class="metric"><span class="k">📄 License</span><span class="v">{{ $metrics['license'] }}</span></div>
            @endif

            @if ($compat !== null)
                <div class="section-block">
                    <div class="h">🖥 Will it work on Laravel {{ $compat['laravel'] }}?</div>
                    @if ($compat['latest_compatible'] === true)
                        <div class="ok">✔ YES — The latest release ({{ $compat['latest_version'] }}) supports Laravel {{ $compat['laravel'] }}.</div>
                    @elseif ($compat['latest_compatible'] === null)
                        <div class="warn">~ No explicit Laravel requirement found — the package looks framework-agnostic.</div>
                    @else
                        <div class="bad">✘ NO — The latest release ({{ $compat['latest_version'] }}) does not support Laravel {{ $compat['laravel'] }}.</div>
                        @if ($compat['compatible_version'] !== null)
                            <div class="warn">→ Install {{ $report->package }}:{{ $compat['compatible_version'] }} instead.</div>
                        @else
                            <div class="bad">→ No release of this package supports Laravel {{ $compat['laravel'] }}.</div>
                        @endif
                    @endif
                </div>
            @endif

            @if (count($report->advisories) > 0)
                <div class="section-block">
                    <div class="h bad">🛡 Security advisories ({{ count($report->advisories) }})</div>
                    @foreach (array_slice($report->advisories, 0, 5) as $advisory)
                        <div class="bad">
                            •
                            @if (! empty($advisory['link']))
                                <a href="{{ $advisory['link'] }}" target="_blank" rel="noopener">{{ $advisory['title'] }}</a>
                            @else
                                {{ $advisory['title'] }}
                            @endif
                            @if (! empty($advisory['cve'])) [{{ $advisory['cve'] }}] @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="section-block">
                <div class="h {{ $statusLevel === 'healthy' ? 'ok' : ($statusLevel === 'caution' ? 'warn' : 'bad') }}">✔ Recommendation</div>
                <div>{{ $report->recommendation }}</div>
            </div>

            @if ($report->aiVerdict !== null)
                <div class="section-block">
                    <div class="h" style="color: #c4b5fd;">🤖 AI Verdict</div>
                    <div>{{ $report->aiVerdict }}</div>
                </div>
            @endif

            <div class="section-block">
                <div class="h" style="color: #67e8f9;">🔗 Sources <span style="color:#9ca3af; font-weight:400;">(verify every number yourself)</span></div>
                <div>Packagist: <a href="{{ $report->sources['packagist'] }}" target="_blank" rel="noopener">{{ $report->sources['packagist'] }}</a></div>
                @if (! empty($report->sources['github']))
                    <div>GitHub: <a href="{{ $report->sources['github'] }}" target="_blank" rel="noopener">{{ $report->sources['github'] }}</a></div>
                @endif
            </div>

            @if (count($report->alternatives) > 0)
                <div class="section-block">
                    <div class="h warn">💡 Alternatives <span style="color:#9ca3af; font-weight:400;">(similar packages, by usage)</span></div>
                    @foreach ($report->alternatives as $alternative)
                        <div class="alt-row">
                            <a class="n" href="{{ route('health-monitor.check', ['package' => $alternative['name'], 'laravel' => $laravel]) }}">{{ $alternative['name'] }}</a>
                            <span class="d">{{ number_format((int) $alternative['downloads']) }} downloads</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
