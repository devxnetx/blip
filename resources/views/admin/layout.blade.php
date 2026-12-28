<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Админ') — Kostaa</title>
    @include('partials.theme')
    @include('partials.icons')
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--paper);
            color: var(--ink);
            font-family: "Sofia Sans", sans-serif;
        }

        a { color: inherit; }

        .shell { display: flex; min-height: 100vh; }

        .side {
            width: 240px;
            flex: none;
            display: flex;
            flex-direction: column;
            gap: 18px;
            padding: 22px 14px;
            background: var(--card);
            border-right: 1px solid var(--line);
            position: sticky;
            top: 0;
            height: 100vh;
        }

        .brand-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding-right: 4px;
        }

        .mark {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
            min-width: 0;
            color: var(--ink);
            font-weight: 700;
            font-size: 22px;
            letter-spacing: -0.04em;
            text-decoration: none;
            padding: 0 0 0 12px;
        }


        .mark img { width: 22px; height: 28px; display: block; }

        .mark i { color: var(--pin); font-style: normal; }

        .side nav { display: flex; flex-direction: column; gap: 4px; }

        .nav-label {
            margin: 16px 12px 2px;
            color: var(--faint);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .nav-label:first-child { margin-top: 4px; }

        .side nav a, .side button, .button {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 0;
            border-radius: 12px;
            background: transparent;
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            text-align: left;
            padding: 10px 12px;
            cursor: pointer;
        }

        .side nav a.on { background: var(--solid); color: var(--on-solid); }
        .side nav a.map-link { color: var(--pin); }

        .nav-count {
            margin-left: auto;
            min-width: 20px;
            padding: 1px 6px;
            border-radius: 999px;
            background: var(--solid);
            color: var(--on-solid);
            font-size: 12px;
            font-weight: 700;
            text-align: center;
        }

        .side nav a.on .nav-count { background: var(--card); color: var(--ink); }

        .pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            background: var(--solid);
            color: var(--on-solid);
            font-size: 12px;
            font-weight: 700;
        }

        .message-body { white-space: pre-wrap; margin: 0; line-height: 1.5; }

        .icon { width: 16px; height: 16px; flex: none; display: block; }
        .side .icon { width: 18px; height: 18px; }
        .sprite { position: absolute; width: 0; height: 0; overflow: hidden; }

        .side-foot { margin-top: auto; }
        .who { display: block; padding: 0 12px 8px; color: var(--muted); font-weight: 700; }
        .side-foot button { width: 100%; }

        main { flex: 1; min-width: 0; padding: 28px 32px 64px; }

        .page-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 22px;
        }

        h1 { margin: 0; font-size: 32px; letter-spacing: -0.03em; }

        .lede { margin: 8px 0 0; color: var(--muted); max-width: 62ch; }

        .page-head .actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-left: auto;
        }

        .page-head .actions form,
        .cell-actions form { display: flex; margin: 0; }

        .page-head .actions a,
        .page-head .actions button,
        .cell-actions a,
        .cell-actions button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 0;
            border-radius: 999px;
            background: var(--field);
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            padding: 8px 12px;
            cursor: pointer;
            white-space: nowrap;
        }

        .cell-actions {
            display: inline-flex;
            justify-content: flex-end;
            align-items: center;
            gap: 6px;
            vertical-align: middle;
        }

        .cell-actions a,
        .cell-actions button { font-size: 13px; padding: 6px 10px; }

        .page-head .actions .solid,
        .cell-actions .solid,
        .button.solid { background: var(--solid); color: var(--on-solid); }

        .page-head .actions .danger,
        .cell-actions .danger,
        .button.danger { background: var(--danger); color: var(--on-danger); }

        .page-head .actions .good,
        .cell-actions .good { background: #1f7a4d; color: #fff; }

        .card {
            background: var(--card);
            border-radius: 22px;
            padding: 18px;
            margin-bottom: 16px;
        }

        .status, .error {
            border-radius: 14px;
            padding: 12px 14px;
            margin: 0 0 16px;
        }

        .status { background: var(--notice-bg); color: var(--notice-ink); }
        .error { background: rgba(255, 90, 80, 0.16); color: var(--danger); }


        table { width: 100%; border-collapse: collapse; }

        th, td {
            text-align: left;
            padding: 12px 8px;
            border-bottom: 1px solid var(--line);
            vertical-align: middle;
        }

        th { color: var(--muted); font-size: 13px; font-weight: 700; }
        th.actions, td.actions { text-align: right; }
        td.actions { width: 1%; vertical-align: middle; }
        /* The buttons stay in reach when a wide table scrolls. */
        th.actions, td.actions { position: sticky; right: 0; background: var(--card); }
        .wrap td:first-child { min-width: 180px; }
        td.date { font-size: 13px; white-space: nowrap; color: var(--ink); }
        .subdate {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 0 0 16px;
        }

        .filters a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1.5px solid var(--line);
            border-radius: 999px;
            color: var(--muted);
            font-weight: 700;
            text-decoration: none;
            padding: 6px 12px;
        }

        .filters a.on {
            border-color: var(--ink);
            background: var(--solid);
            color: var(--on-solid);
        }

        .filters .count {
            min-width: 1.2em;
            text-align: center;
        }

        .wrap { overflow: auto; }

        .pill {
            display: inline-block;
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 13px;
            font-weight: 700;
            background: var(--notice-bg);
            color: var(--notice-ink);
        }

        .pill.off { background: rgba(255, 90, 80, 0.16); color: var(--danger); }


        label { display: block; margin-top: 12px; font-weight: 700; }

        input, textarea, select {
            width: min(640px, 100%);
            margin-top: 6px;
            border: 0;
            border-radius: 14px;
            background: var(--field);
            padding: 12px 14px;
            font: inherit;
            color: var(--ink);
        }

        textarea { resize: vertical; }

        select[multiple] { width: 100%; min-height: 220px; }

        label.check {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
        }

        label.check input { width: auto; margin: 0; }

        .compose { max-width: 720px; padding: 6px 6px 14px; }

        .mail-row {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 12px;
            border-bottom: 1px solid var(--line);
        }

        .mail-row:focus-within { z-index: 5; }

        .mail-row > label {
            width: 72px;
            flex: none;
            margin: 9px 0 0;
            color: var(--muted);
            font-size: 14px;
        }

        .compose .mail-row > input {
            flex: 1;
            width: auto;
            min-width: 0;
            margin: 0;
            padding: 8px 0;
            background: transparent;
            border-radius: 0;
        }

        .pick {
            position: relative;
            flex: 1;
            min-width: 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            min-height: 38px;
        }

        .pick-search {
            flex: 1 1 140px;
            width: auto;
            min-width: 120px;
            margin: 0;
            padding: 6px 0;
            background: transparent;
            border-radius: 0;
        }

        .pick-search:focus,
        .compose .mail-row > input:focus { outline: none; }

        .chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            max-width: 100%;
            padding: 4px 6px 4px 10px;
            border-radius: 999px;
            background: var(--field);
            border: 1px solid var(--line);
            font-size: 14px;
            font-weight: 600;
        }

        .chip span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 240px;
        }

        .chip button {
            border: 0;
            background: transparent;
            color: var(--muted);
            font: inherit;
            font-weight: 700;
            line-height: 1;
            padding: 0 4px;
            cursor: pointer;
        }

        .pick-menu {
            position: absolute;
            z-index: 8;
            left: 0;
            right: 0;
            top: calc(100% + 6px);
            max-height: 260px;
            overflow: auto;
            padding: 6px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: var(--card);
            box-shadow: var(--shadow);
        }

        .pick-menu button {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            width: 100%;
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: var(--ink);
            font: inherit;
            text-align: left;
            padding: 8px 10px;
            cursor: pointer;
        }

        .pick-menu button small { color: var(--muted); font-size: 13px; }
        .pick-menu button.on,
        .pick-menu button:hover { background: var(--field); }
        .pick-menu p { margin: 8px 10px; color: var(--muted); }

        .letter {
            margin: 10px 8px 0;
            background: var(--fill);
            color: var(--ink);
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: hidden;
        }

        .letter-head { padding: 22px 24px 16px; background: var(--fill); }
        .letter-head img { display: block; width: 180px; height: auto; }
        .letter-rule { height: 3px; background: var(--pin); }
        .letter-bar { display: flex; flex-wrap: wrap; gap: 6px; padding: 12px 16px 0; }
        .letter-bar button {
            border: 0;
            border-radius: 999px;
            background: var(--fill);
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            font-size: 13px;
            padding: 6px 10px;
            cursor: pointer;
        }
        .letter .editor { margin: 10px 16px 18px; }
        .letter-foot {
            margin: 0;
            padding: 14px 24px 18px;
            background: var(--fill);
            border-top: 1px solid var(--line);
            font-size: 13px;
            line-height: 1.5;
            color: var(--muted);
        }
        .letter-foot a { color: var(--pin); }
        .editor-bar { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .editor-bar button {
            border: 0;
            border-radius: 999px;
            background: var(--fill);
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            font-size: 13px;
            padding: 6px 10px;
            cursor: pointer;
        }
        .editor {
            min-height: 180px;
            background: var(--fill);
            color: var(--ink);
            border-radius: 14px;
            padding: 12px 14px;
            line-height: 1.5;
        }
        .editor:focus { outline: 2px solid var(--pin); }

        .venue-search {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 16px;
        }

        .venue-search input { margin-top: 0; }

        .venue-search button {
            border: 0;
            border-radius: 999px;
            background: var(--solid);
            color: var(--on-solid);
            font: inherit;
            font-weight: 700;
            padding: 12px 16px;
            cursor: pointer;
        }

        .photos {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .photos img {
            width: 140px;
            height: 105px;
            object-fit: cover;
            border-radius: 14px;
            background: var(--field);
        }

        .form-actions { display: flex; justify-content: flex-end; margin-top: 16px; }
        .form-actions button {
            border: 0;
            border-radius: 999px;
            background: var(--solid);
            color: var(--on-solid);
            font: inherit;
            font-weight: 700;
            padding: 10px 16px;
            cursor: pointer;
        }

        .meta { color: var(--muted); margin: 4px 0; }
        .story { margin: 14px 0 0; white-space: pre-wrap; line-height: 1.45; }

        code { font-size: 13px; word-break: break-all; }

        .pager {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin: 0 0 16px;
        }

        .pager a, .pager span {
            display: inline-block;
            border-radius: 999px;
            background: var(--field);
            color: var(--ink);
            font-weight: 700;
            text-decoration: none;
            padding: 8px 14px;
            min-width: 42px;
            text-align: center;
        }

        .pager .on { background: var(--solid); color: var(--on-solid); }
        .pager .off { color: var(--faint); }
        .pager .gap { background: transparent; min-width: 0; padding: 8px 2px; color: var(--muted); }

        .facts { display: flex; gap: 18px; flex-wrap: wrap; margin: 0 0 8px; }
        .facts div { min-width: 120px; }
        .facts b { display: block; font-size: 20px; }
        .facts span { color: var(--muted); font-size: 13px; }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }

        .stat { margin: 0; }
        .stat b { display: block; font-size: 28px; letter-spacing: -0.03em; }
        .stat span { color: var(--muted); font-weight: 700; }

        h2 { margin: 8px 0 12px; font-size: 20px; }

        .switch {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 16px;
        }

        .switch input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
        }

        .switch i {
            width: 44px;
            height: 26px;
            border-radius: 999px;
            background: var(--line);
            position: relative;
            flex: none;
        }

        .switch i::after {
            content: "";
            position: absolute;
            top: 3px;
            left: 3px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: var(--field);
        }

        .switch input:checked + i { background: var(--solid); }
        .switch input:checked + i::after { transform: translateX(18px); }
        .switch input:focus-visible + i { outline: 2px solid var(--pin); outline-offset: 2px; }
        .switch.compact { margin-top: 0; position: relative; }

        @media (max-width: 800px) {
            .shell { flex-direction: column; }
            .side { width: auto; height: auto; position: static; border-right: 0; border-bottom: 1px solid var(--line); }
            main { padding: 20px 16px 48px; }
            .page-head { flex-direction: column; }
            .mail-row { flex-direction: column; gap: 2px; }
            .mail-row > label { width: auto; margin: 0; }
            .stats { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
    @include('admin.icons')
    <div class="shell">
        <aside class="side">
            <div class="brand-row">
                <a class="mark" href="{{ route('admin.devices') }}">@include('partials.logo', ['height' => 28])<span>Kostaa</span></a>
                <button type="button" class="theme-switch" id="theme-switch" aria-pressed="false" aria-label="Тъмен режим"><i aria-hidden="true"></i></button>
            </div>
            <nav>
                @include('admin.nav')
            </nav>
            <div class="side-foot">
                <span class="who">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit">@include('admin.icon', ['name' => 'out']) Изход</button>
                </form>
            </div>
        </aside>
        <main>
            @if (session('status'))
                <p class="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <p class="error">{{ $errors->first() }}</p>
            @endif
            @yield('content')
        </main>
    </div>
    <script>
        (function () {
            var button = document.getElementById('theme-switch');
            if (!button) return;
            function paint(dark) {
                if (dark) document.documentElement.removeAttribute('data-theme');
                else document.documentElement.setAttribute('data-theme', 'light');
                button.setAttribute('aria-pressed', dark ? 'true' : 'false');
            }
            paint(document.documentElement.getAttribute('data-theme') !== 'light');
            button.addEventListener('click', function () {
                var dark = document.documentElement.getAttribute('data-theme') === 'light';
                paint(dark);
                try { localStorage.setItem('kostaa-theme', dark ? 'dark' : 'light'); } catch (e) {}
            });
        })();
    </script>
    @stack('scripts')
</body>
</html>
