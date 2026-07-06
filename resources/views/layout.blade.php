<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Laravel Health Monitor')</title>
    <style>
        :root {
            --bg: #f1f5f9;
            --card: #ffffff;
            --dark: #16181d;
            --dark-line: #262a33;
            --text: #0f172a;
            --muted: #64748b;
            --border: #e2e8f0;
            --green: #22c55e;
            --green-dark: #16a34a;
            --yellow: #eab308;
            --red: #ef4444;
            --blue: #3b82f6;
            --purple: #8b5cf6;
            --orange: #f59e0b;
            --cyan: #06b6d4;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            padding: 32px 16px 64px;
        }
        .wrap { max-width: 1060px; margin: 0 auto; }
        a { color: var(--blue); text-decoration: none; }
        a:hover { text-decoration: underline; }

        .masthead { display: flex; align-items: center; gap: 14px; margin-bottom: 6px; }
        .masthead .logo { font-size: 40px; line-height: 1; }
        .masthead h1 { font-size: 30px; letter-spacing: -0.5px; }
        .tagline { color: var(--muted); margin: 0 0 26px 54px; font-size: 15px; }

        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 22px 24px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }
        .card h2 { font-size: 17px; margin-bottom: 14px; }

        .alert {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            border-radius: 10px;
            padding: 12px 16px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        /* search form */
        .search-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .search-form input[type="text"] {
            flex: 1 1 260px;
            padding: 11px 14px;
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 15px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .search-form input[type="text"]:focus { outline: 2px solid var(--blue); border-color: transparent; }
        .search-form .laravel-field { display: flex; align-items: center; gap: 8px; color: var(--muted); font-size: 14px; }
        .search-form input[name="laravel"] { width: 64px; flex: none; }
        .search-form label.opt { display: flex; align-items: center; gap: 6px; color: var(--muted); font-size: 14px; }
        .btn {
            background: var(--green-dark);
            color: #fff;
            border: 0;
            border-radius: 10px;
            padding: 11px 22px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn:hover { background: #15803d; }

        /* installed packages table */
        .pkg-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .pkg-table th, .pkg-table td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--border); }
        .pkg-table th { color: var(--muted); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.4px; }
        .pkg-table td.name { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; white-space: nowrap; }
        .pkg-table td.desc { color: var(--muted); }
        .pkg-table tr:last-child td { border-bottom: 0; }
        .chip {
            display: inline-block;
            font-size: 11px;
            font-weight: 600;
            border-radius: 999px;
            padding: 2px 9px;
            margin-left: 8px;
            vertical-align: middle;
        }
        .chip.dev { background: #fef9c3; color: #854d0e; }
        .chip.direct { background: #dcfce7; color: #166534; }
        .chip.local { background: #e0e7ff; color: #3730a3; }
        .check-link { font-weight: 600; white-space: nowrap; }
        .no-check { color: var(--muted); font-size: 12px; white-space: nowrap; }

        /* list / grid view toggle */
        .pkg-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .pkg-toolbar h2 { margin-bottom: 0; }
        .view-toggle { display: inline-flex; border: 1px solid var(--border); border-radius: 10px; overflow: hidden; }
        .view-toggle button {
            background: var(--card); border: 0; padding: 7px 14px; font-size: 13px; font-weight: 600;
            color: var(--muted); cursor: pointer;
        }
        .view-toggle button + button { border-left: 1px solid var(--border); }
        .view-toggle button.active { background: var(--blue); color: #fff; }

        .pkg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; }
        .pkg-grid[hidden] { display: none; }
        .pkg-card {
            border: 1px solid var(--border); border-radius: 12px; padding: 14px 16px;
            display: flex; flex-direction: column; gap: 8px;
            background: var(--card); box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .pkg-card-name { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; font-size: 14px; word-break: break-all; }
        .pkg-card-meta { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
        .pkg-card-meta .chip { margin-left: 0; }
        .pkg-card-version { font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; margin-right: 4px; }
        .pkg-card-desc { color: var(--muted); font-size: 13px; flex: 1; }
        .pkg-card-action { font-size: 14px; }

        /* report */
        .report-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
        .report-head .pkg { display: flex; gap: 14px; align-items: flex-start; }
        .report-head .pkg-icon { font-size: 34px; line-height: 1.1; }
        .report-head h2 { font-size: 22px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; margin-bottom: 2px; }
        .report-head .desc { color: var(--muted); font-size: 14px; max-width: 560px; }
        .score-badge { text-align: center; border-radius: 12px; padding: 10px 18px; border: 2px solid; min-width: 130px; }
        .score-badge .num { font-size: 24px; font-weight: 800; }
        .score-badge .label { font-size: 13px; font-weight: 600; }
        .healthy { color: var(--green-dark); border-color: var(--green); background: #f0fdf4; }
        .caution { color: #a16207; border-color: var(--yellow); background: #fefce8; }
        .risky { color: #b91c1c; border-color: var(--red); background: #fef2f2; }

        .report-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 820px) { .report-grid { grid-template-columns: 1fr; } }

        /* dimensions */
        .dim-row { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; font-size: 14px; }
        .dim-row .dim-label { width: 130px; flex: none; font-weight: 600; }
        .dim-row .bar { flex: 1; height: 10px; border-radius: 999px; background: #e2e8f0; overflow: hidden; }
        .dim-row .bar span { display: block; height: 100%; border-radius: 999px; }
        .dim-row .dim-score { width: 62px; flex: none; text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; }

        .overall { display: flex; align-items: center; gap: 22px; margin-top: 22px; }
        .ring { position: relative; width: 130px; height: 130px; flex: none; }
        .ring svg { transform: rotate(-90deg); }
        .ring .ring-text {
            position: absolute; inset: 0;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            font-weight: 800; font-size: 30px;
        }
        .ring .ring-text small { font-size: 12px; font-weight: 600; color: var(--muted); }
        .overall .verdict .status { font-weight: 700; font-size: 17px; }
        .overall .verdict p { color: var(--muted); font-size: 14px; margin-top: 4px; max-width: 240px; }

        /* dark metrics panel */
        .dark-panel {
            background: var(--dark);
            color: #e5e7eb;
            border-radius: 14px;
            padding: 20px 22px;
            font-size: 14px;
        }
        .dark-panel .metric { display: flex; justify-content: space-between; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--dark-line); }
        .dark-panel .metric:last-child { border-bottom: 0; }
        .dark-panel .metric .k { color: #9ca3af; }
        .dark-panel .metric .v { font-weight: 600; font-variant-numeric: tabular-nums; }

        .section-block { margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--dark-line); }
        .section-block .h { font-weight: 700; margin-bottom: 6px; }
        .ok { color: #4ade80; }
        .warn { color: #facc15; }
        .bad { color: #f87171; }
        .dark-panel a { color: #a5b4fc; word-break: break-all; }
        .alt-row { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
        .alt-row .n { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .alt-row .d { color: #9ca3af; white-space: nowrap; }

        .back { display: inline-block; margin-bottom: 18px; font-weight: 600; }
        .footer { margin-top: 30px; color: var(--muted); font-size: 13px; text-align: center; }

        /* project audit */
        .audit-cta {
            display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;
            background: linear-gradient(135deg, #0f172a, #1e293b);
            color: #e2e8f0; border: 0;
        }
        .audit-cta h2 { color: #fff; margin-bottom: 4px; }
        .audit-cta p { color: #94a3b8; font-size: 14px; max-width: 620px; }
        .btn.audit { background: var(--blue); }
        .btn.audit:hover { background: #2563eb; }

        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 20px; }
        .stat {
            background: var(--card); border: 1px solid var(--border); border-radius: 12px;
            padding: 14px 16px; text-align: center;
        }
        .stat .n { font-size: 26px; font-weight: 800; }
        .stat .l { font-size: 12px; color: var(--muted); margin-top: 2px; }
        .stat.good .n { color: var(--green-dark); }
        .stat.warn .n { color: #a16207; }
        .stat.bad .n { color: #b91c1c; }

        .sev { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 10px; text-transform: uppercase; letter-spacing: 0.4px; }
        .sev.critical { background: #fee2e2; color: #b91c1c; }
        .sev.warning { background: #fef9c3; color: #854d0e; }
        .sev.info { background: #e0f2fe; color: #075985; }

        .finding { border: 1px solid var(--border); border-left: 4px solid var(--border); border-radius: 10px; padding: 12px 16px; margin-bottom: 10px; font-size: 14px; }
        .finding.critical { border-left-color: var(--red); background: #fef7f7; }
        .finding.warning { border-left-color: var(--yellow); background: #fefdf5; }
        .finding.info { border-left-color: var(--cyan); }
        .finding .f-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 4px; }
        .finding .f-title { font-weight: 700; }
        .finding .f-file { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; color: var(--muted); }
        .finding .f-advice { color: var(--muted); }
        .finding pre {
            margin-top: 8px; background: var(--dark); color: #e5e7eb; border-radius: 8px;
            padding: 8px 12px; font-size: 12px; overflow-x: auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }

        .hygiene-row { display: flex; gap: 10px; align-items: baseline; padding: 8px 0; border-bottom: 1px solid var(--border); font-size: 14px; }
        .hygiene-row:last-child { border-bottom: 0; }
        .hygiene-row .mark { flex: none; font-weight: 700; }
        .hygiene-row .mark.pass { color: var(--green-dark); }
        .hygiene-row .mark.fail { color: #b91c1c; }
        .hygiene-row .t { font-weight: 600; flex: none; min-width: 160px; }
        .hygiene-row .d { color: var(--muted); }

        .score-pill { display: inline-block; font-weight: 700; border-radius: 999px; padding: 2px 12px; font-size: 13px; }
        .score-pill.healthy { background: #dcfce7; color: #166534; }
        .score-pill.caution { background: #fef9c3; color: #854d0e; }
        .score-pill.risky { background: #fee2e2; color: #b91c1c; }
        .note { color: var(--muted); font-size: 13px; margin-top: 10px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="masthead">
        <div class="logo">❤️‍🩹</div>
        <h1>Laravel Health Monitor</h1>
    </div>
    <p class="tagline">Check the health of any PHP/Laravel package — installed or not — before you trust it.</p>

    @yield('content')

    <div class="footer">
        laravel-health-monitor · live data from Packagist + GitHub · also available as <code>php artisan package:health vendor/package</code>
    </div>
</div>
</body>
</html>
