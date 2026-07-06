@extends('health-monitor::layout')

@section('title', 'Laravel Health Monitor — Package Health')

@section('content')
    @if (! empty($error))
        <div class="alert">{{ $error }}</div>
    @endif

    <div class="card audit-cta">
        <div>
            <h2>🛡 Full project audit</h2>
            <p>Checks every installed package against the Packagist security-advisory database, health-scores your
               direct requirements, and scans your application code for malware indicators and hygiene problems.</p>
        </div>
        <a class="btn audit" style="text-decoration:none;" href="{{ route('health-monitor.audit') }}">Run project audit</a>
    </div>

    <div class="card">
        <h2>Check any package</h2>
        <form class="search-form" method="GET" action="{{ route('health-monitor.check') }}">
            <input type="text" name="package" id="lhm-package" aria-label="Package name"
                   placeholder="vendor/package — e.g. spatie/laravel-permission" required
                   pattern="[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+">
            <label class="laravel-field" for="lhm-laravel">
                Laravel
                <input type="text" name="laravel" id="lhm-laravel" value="{{ $laravelVersion }}" placeholder="12">
            </label>
            @if ($aiAvailable)
                <label class="opt"><input type="checkbox" name="ai" value="1"> AI verdict</label>
            @endif
            <label class="opt"><input type="checkbox" name="fresh" value="1"> Fresh data</label>
            <button class="btn" type="submit">Check health</button>
        </form>
    </div>

    <div class="card">
        <div class="pkg-toolbar">
            <h2>Installed in this project ({{ count($packages) }})</h2>
            <div class="view-toggle" role="group" aria-label="View mode">
                <button type="button" id="lhm-view-list" class="active" aria-label="List view">☰ List</button>
                <button type="button" id="lhm-view-grid" aria-label="Grid view">▦ Grid</button>
            </div>
        </div>

        @if (count($packages) === 0)
            <p style="color: var(--muted); font-size: 14px;">No composer.lock found in the application root.</p>
        @else
            <table class="pkg-table" id="lhm-pkg-list">
                <thead>
                <tr>
                    <th>Package</th>
                    <th>Version</th>
                    <th>Description</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($packages as $package)
                    <tr>
                        <td class="name">
                            {{ $package['name'] }}
                            @if ($package['direct'])
                                <span class="chip direct">direct</span>
                            @endif
                            @if ($package['dev'])
                                <span class="chip dev">dev</span>
                            @endif
                            @if (! empty($package['local']))
                                <span class="chip local">local</span>
                            @endif
                        </td>
                        <td>{{ $package['version'] }}</td>
                        <td class="desc">{{ \Illuminate\Support\Str::limit((string) $package['description'], 80) }}</td>
                        <td>
                            @if (empty($package['local']))
                                <a class="check-link"
                                   href="{{ route('health-monitor.check', ['package' => $package['name'], 'laravel' => $laravelVersion]) }}">
                                    Check health →
                                </a>
                            @else
                                <span class="no-check" title="Installed from a local path repository — not on Packagist">not on Packagist</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            <div class="pkg-grid" id="lhm-pkg-grid" hidden>
                @foreach ($packages as $package)
                    <div class="pkg-card">
                        <div class="pkg-card-name">{{ $package['name'] }}</div>
                        <div class="pkg-card-meta">
                            <span class="pkg-card-version">{{ $package['version'] }}</span>
                            @if ($package['direct'])
                                <span class="chip direct">direct</span>
                            @endif
                            @if ($package['dev'])
                                <span class="chip dev">dev</span>
                            @endif
                            @if (! empty($package['local']))
                                <span class="chip local">local</span>
                            @endif
                        </div>
                        <div class="pkg-card-desc">{{ \Illuminate\Support\Str::limit((string) $package['description'], 90) }}</div>
                        <div class="pkg-card-action">
                            @if (empty($package['local']))
                                <a class="check-link"
                                   href="{{ route('health-monitor.check', ['package' => $package['name'], 'laravel' => $laravelVersion]) }}">
                                    Check health →
                                </a>
                            @else
                                <span class="no-check" title="Installed from a local path repository — not on Packagist">not on Packagist</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <script>
                (function () {
                    var list = document.getElementById('lhm-pkg-list');
                    var grid = document.getElementById('lhm-pkg-grid');
                    var btnList = document.getElementById('lhm-view-list');
                    var btnGrid = document.getElementById('lhm-view-grid');

                    function apply(view) {
                        var isGrid = view === 'grid';
                        list.hidden = isGrid;
                        grid.hidden = !isGrid;
                        btnList.classList.toggle('active', !isGrid);
                        btnGrid.classList.toggle('active', isGrid);
                        try { localStorage.setItem('lhm-view', view); } catch (e) {}
                    }

                    btnList.addEventListener('click', function () { apply('list'); });
                    btnGrid.addEventListener('click', function () { apply('grid'); });

                    var saved = null;
                    try { saved = localStorage.getItem('lhm-view'); } catch (e) {}
                    if (saved === 'grid') { apply('grid'); }
                })();
            </script>
        @endif
    </div>
@endsection
