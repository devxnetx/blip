<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    @include('partials.umami')
    <link rel="stylesheet" href="{{ asset('vendor/maplibre-gl/5.15.0/maplibre-gl.css') }}?v=5.15.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sofia+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <style>
        :root {
            --paper: #e7e4de;
            --ink: #1c1b19;
            --muted: #5e5a54;
            --faint: #8a847a;
            --card: #f6f4ef;
            --pin: #c2410c;
            --line: #d9d6d0;
        }

        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; background: var(--line); color: var(--ink); font-family: "Sofia Sans", sans-serif; }
        #map { position: absolute; inset: 0; z-index: 0; background: var(--line); }
        #edges { position: fixed; inset: 0; z-index: 500; pointer-events: none; }
        .kostaa-icon { background: none; border: none; }

        .bubble-wrap { display: flex; flex-direction: column; justify-content: flex-end; align-items: center; width: 240px; cursor: pointer; }
        .bubble-card { display: flex; flex-direction: column; align-items: center; max-width: 240px; }
        .bubble-card.tail-right { align-items: flex-end; }
        .bubble-card.tail-left { align-items: flex-start; }
        .bubble-card.tail-right .tail { margin-right: 14px; }
        .bubble-card.tail-left .tail { margin-left: 14px; }
        .bubble { display: flex; align-items: flex-start; gap: 8px; max-width: 240px; background: #fff; color: var(--ink); border-radius: 14px; padding: 4px; box-shadow: 0 6px 16px rgba(28, 27, 25, 0.28); }
        .bubble-card.is-selected .bubble { position: relative; box-shadow: 0 6px 16px rgba(28, 27, 25, 0.28), 0 0 0 1.5px #ff8a3d, 0 0 8px 1px rgba(255, 106, 26, 0.7); }
        .bubble img { width: 0; height: 0; flex: none; border-radius: 10px; object-fit: cover; display: block; background: #efece6; }
        .bubble .meta { display: flex; flex-direction: column; justify-content: flex-start; align-items: stretch; gap: 1px; min-width: 0; flex: 1 1 auto; align-self: flex-start; }
        .bubble span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; width: 100%; max-height: 2.4em; font-size: 13px; font-weight: 600; line-height: 1.2; }
        .bubble small, .bubble small.pair i { display: block; margin: 0; padding: 0; color: #5e5a54; font-size: 11px; font-style: normal; font-weight: 600; line-height: 1.2; }
        @media (min-width: 801px) {
            .bubble small.pair { display: block; width: max-content; max-width: 208px; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: 10px; }
            .bubble small.pair i { display: inline; font-size: 10px; white-space: nowrap; }
        }
        .maplibregl-map, .bubble, .fan-stack { font-family: "Sofia Sans", sans-serif; }
        .tail { width: 0; height: 0; border-left: 7px solid transparent; border-right: 7px solid transparent; border-top: 8px solid #fff; filter: drop-shadow(0 2px 1px rgba(28, 27, 25, 0.28)); }
        .fan-stack {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 156px;
            cursor: pointer;
        }

        /* A new pin fades in where it belongs. It never slides in from another place. */
        .is-new > * { animation: pin-in 160ms ease-out; }
        @keyframes pin-in { from { opacity: 0; } }

        /* The exact place of a pin that is inside a group. */
        .pin-dot {
            display: block;
            width: 11px;
            height: 11px;
            border: 2px solid #fff;
            border-radius: 50%;
            background: var(--pin);
            box-shadow: 0 1px 3px rgba(28, 27, 25, 0.45);
        }

        .is-flat { font-size: inherit; line-height: inherit; }
        .is-flat .leaflet-control-attribution { font-size: 11px; }

        @media (prefers-reduced-motion: reduce) {
            .is-new > * { animation: none; }
        }
        .fan { position: relative; width: 64px; height: 58px; }
        .fan-caption { width: 156px; margin-top: 4px; display: flex; flex-direction: column; gap: 1px; padding: 4px 6px; border-radius: 8px; background: #fff; box-shadow: 0 3px 8px rgba(28, 27, 25, 0.28); }
        .fan-name { display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; color: #1c1b19; font-size: 11px; font-weight: 600; line-height: 14px; text-align: center; }
        .fan-more { display: block; margin: 0; color: #5e5a54; font-size: 10px; font-weight: 600; line-height: 13px; text-align: center; }
        .fan .card { position: absolute; width: 40px; height: 48px; border: 2px solid #fff; border-radius: 3px; background: #fff; box-shadow: 0 3px 8px rgba(28, 27, 25, 0.32); overflow: hidden; }
        .fan img, .fan .blank { width: 100%; height: 100%; display: block; object-fit: cover; }
        .fan .blank { display: flex; align-items: center; justify-content: center; font-size: 15px; font-weight: 700; }
        .fan-1 .card { left: 12px; top: 4px; }
        .fan-2 .card:nth-child(1) { left: 4px; top: 6px; z-index: 2; transform: rotate(-7deg); }
        .fan-2 .card:nth-child(2) { left: 18px; top: 4px; z-index: 1; transform: rotate(6deg); }
        .fan-3 .card:nth-child(1) { left: 0; top: 6px; z-index: 3; transform: rotate(-8deg); }
        .fan-3 .card:nth-child(2) { left: 12px; top: 2px; z-index: 2; transform: rotate(-1deg); }
        .fan-3 .card:nth-child(3) { left: 22px; top: 6px; z-index: 1; transform: rotate(8deg); }
        .edge-chip { position: absolute; transform: translate(-50%, -50%); display: flex; align-items: center; gap: 4px; height: 40px; padding: 0 8px; border: 2px solid #fff; border-radius: 20px; background: #fff; color: var(--ink); font: inherit; font-weight: 700; cursor: pointer; pointer-events: auto; box-shadow: 0 2px 8px rgba(28, 27, 25, 0.28); }
        .edge-chip svg { width: 18px; height: 14px; flex: none; display: block; }

        .map-top { position: fixed; z-index: 600; top: 12px; left: 16px; right: 16px; display: flex; align-items: center; gap: 8px; }
        .top-left, .top-right { display: flex; align-items: center; gap: 8px; flex: none; }
        .top-right { margin-left: auto; }
        .home { display: inline-flex; align-items: center; gap: 8px; color: var(--ink); background: rgba(246, 244, 239, 0.94); text-decoration: none; font-weight: 700; font-size: 22px; letter-spacing: -0.04em; padding: 6px 12px; border-radius: 999px; box-shadow: 0 1px 2px rgba(28, 27, 25, 0.22); }
        .home img { width: 22px; height: 28px; display: block; }
        .home i { color: var(--pin); font-style: normal; }
        .city-bar { flex: 1; min-width: 0; display: flex; gap: 8px; padding: 4px 2px 8px; overflow-x: auto; scrollbar-width: none; }
        .city-bar::-webkit-scrollbar { display: none; }
        .city-pill, .city-choice { flex: none; border: 0; border-radius: 999px; background: rgba(246, 244, 239, 0.94); color: var(--ink); font: inherit; font-weight: 700; cursor: pointer; box-shadow: 0 1px 2px rgba(28, 27, 25, 0.22); }
        .city-pill { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; }
        .city-count { font-weight: 700; opacity: 0.72; }
        #open-cities { background: var(--ink); color: var(--card); }
        #open-pins { background: var(--pin); color: #fff; }
        .nearby { position: fixed; z-index: 600; top: 16px; right: 16px; bottom: 16px; width: min(380px, calc(100% - 32px)); display: flex; flex-direction: column; background: var(--card); border-radius: 22px; padding: 20px; box-shadow: 0 18px 40px rgba(28, 27, 25, 0.16); }
        .nearby[hidden] { display: none !important; }
        #cities-modal { left: 16px; right: auto; }
        .row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        h2 { margin: 0; font-size: 22px; }
        .linkish { border: 0; background: none; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; }
        .faint { color: var(--faint); }
        #radius { width: 100%; margin: 8px 0 12px; accent-color: var(--pin); }
        #nearby-list { list-style: none; margin: 0; padding: 0; overflow: auto; flex: 1; min-height: 0; }
        #nearby-list li { display: flex; align-items: center; gap: 8px; border-bottom: 1px solid var(--line); }
        #nearby-list .pin-open { display: flex; gap: 12px; align-items: center; flex: 1; min-width: 0; padding: 12px 0; border: 0; background: none; text-align: left; font: inherit; color: inherit; cursor: pointer; }
        #nearby-list .pin-open > span { display: flex; flex-direction: column; min-width: 0; }
        #nearby-list img { width: 48px; height: 48px; border-radius: 10px; object-fit: cover; background: var(--line); }
        #nearby-list strong { display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        #nearby-list small { color: var(--faint); white-space: nowrap; }
        #sheet-one img, #sheet-list img { width: 100%; height: 160px; object-fit: cover; border-radius: 12px; background: var(--line); display: block; }
        #sheet-list { list-style: none; margin: 12px 0 0; padding: 0; overflow: auto; flex: 1; min-height: 0; }
        #sheet-list li { display: flex; align-items: center; gap: 10px; padding: 12px 0; border-bottom: 1px solid var(--line); }
        #sheet-list img { width: 56px; height: 56px; flex: none; }
        #sheet-list strong { display: block; font-size: 14px; line-height: 1.3; }
        #sheet-list small { color: var(--faint); }
        #sheet-one h3 { margin: 12px 0 0; font-size: 20px; line-height: 1.3; }
        #sheet-one .price, #sheet-list .price { margin: 4px 0 0; color: var(--pin); font-weight: 700; }
        #sheet-one .summary { margin: 8px 0 0; color: var(--muted); font-size: 14px; line-height: 1.4; }
        .buy { display: inline-flex; align-items: center; justify-content: center; flex: none; margin-top: 12px; padding: 8px 14px; border-radius: 999px; background: var(--pin); color: #fff; font-weight: 700; text-decoration: none; }
        #sheet-list .buy { margin-top: 0; }
        .more-dots { width: 36px; height: 36px; flex: none; border: 0; border-radius: 18px; background: transparent; color: var(--ink); font: inherit; font-size: 22px; font-weight: 700; cursor: pointer; }
        .list-menu { position: fixed; z-index: 800; display: flex; flex-direction: column; min-width: 148px; padding: 6px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; box-shadow: 0 10px 24px rgba(28, 27, 25, 0.16); }
        .list-menu[hidden] { display: none !important; }
        .list-menu button { border: 0; border-radius: 10px; background: transparent; color: var(--ink); padding: 8px 12px; font: inherit; font-weight: 700; text-align: left; cursor: pointer; }
        .list-menu button:hover { background: rgba(28, 27, 25, 0.06); }
        #city-search { width: 100%; margin-top: 16px; border: 0; border-radius: 12px; background: #fff; padding: 12px 14px; font: inherit; color: var(--ink); }
        #city-list { display: flex; flex-direction: column; gap: 8px; overflow: auto; margin-top: 16px; }
        .city-choice { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; text-align: left; box-shadow: none; background: transparent; border-bottom: 1px solid var(--line); border-radius: 0; }
        .status { position: fixed; z-index: 600; left: 50%; bottom: 18px; transform: translateX(-50%); max-width: min(420px, calc(100% - 32px)); margin: 0; padding: 8px 12px; border-radius: 999px; background: #1c1b19; color: #f6f4ef; font-size: 14px; font-weight: 600; }
        /* Bigger zoom buttons for fingers. */
        @media (pointer: coarse) {
            .maplibregl-ctrl-group button { width: 40px; height: 40px; }
            .is-flat .leaflet-bar a { width: 40px; height: 40px; line-height: 40px; }
        }

        .phone-dock { display: contents; }
        #open-list, #open-cities-mobile { display: none; }
        @media (max-width: 800px) {
            .map-top { display: none; }
            .nearby, #cities-modal { left: 0; right: 0; top: 0; bottom: 0; width: auto; border-radius: 0; }
            .phone-dock { position: fixed; z-index: 600; right: 16px; bottom: 16px; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
            #open-list, #open-cities-mobile { display: inline-flex; align-items: center; justify-content: center; }
            #open-list { width: 48px; height: 48px; border: 0; border-radius: 24px; background: #1c1b19; color: #f6f4ef; }
            #open-cities-mobile { min-height: 48px; padding: 0 18px; border: 1px solid rgba(28, 27, 25, 0.16); background: #1c1b19; color: #f6f4ef; border-radius: 999px; font: inherit; font-weight: 700; box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32); }
            .bars { width: 18px; margin: 0 auto; }
            .bars i { display: block; height: 2px; margin: 3px 0; border-radius: 1px; background: #f6f4ef; }
        }
    </style>
</head>
<body>
    <div id="map" data-items="{{ $itemsUrl }}" data-error="{{ $error }}" data-mode="{{ $mode }}"></div>
    <div id="edges"></div>
    <header class="map-top">
        <div class="top-left">
            <a class="home" href="{{ url('/') }}" target="_blank" rel="noopener"><img src="{{ asset('brand/icon.svg') }}" alt="" width="22" height="28"><span><i>KO</i>staa</span></a>
        </div>
        <nav class="city-bar" id="city-bar" aria-label="Градове">
            <button class="city-pill" id="open-cities" type="button">Още</button>
        </nav>
        <div class="top-right">
            <button class="city-pill" id="open-pins" type="button">Пинове</button>
        </div>
    </header>
    <div class="phone-dock">
        <button id="open-list" type="button" aria-label="Пинове наблизо"><span class="bars"><i></i><i></i><i></i></span></button>
        <button class="city-pill" id="open-cities-mobile" type="button">Градове</button>
    </div>
    <p class="status" id="embed-status" hidden></p>
    <section class="nearby" id="nearby" hidden>
        <div class="row">
            <h2>Наблизо</h2>
            <button class="linkish" id="nearby-close" type="button">Затвори</button>
        </div>
        <p id="radius-label"><b>5 км</b></p>
        <input id="radius" type="range" min="1" max="30" step="1" value="5" aria-label="Радиус в километри">
        <p class="faint" id="nearby-status"></p>
        <ul id="nearby-list"></ul>
        <div class="list-menu" id="list-menu" hidden>
            <button type="button" data-act="open">Отвори</button>
        </div>
    </section>
    <section class="nearby" id="sheet" hidden>
        <div class="row">
            <h2 id="sheet-title">Пин</h2>
            <button class="linkish" id="sheet-close" type="button">Затвори</button>
        </div>
        <div id="sheet-one" hidden>
            <img id="sheet-photo" alt="" hidden>
            <h3 id="sheet-name"></h3>
            <p class="price" id="sheet-price" hidden></p>
            <p class="summary" id="sheet-summary" hidden></p>
            <a class="buy" id="sheet-cta" target="_top" hidden>Купи</a>
        </div>
        <ul id="sheet-list" hidden></ul>
    </section>
    <section class="nearby" id="cities-modal" hidden>
        <div class="row">
            <h2>Градове</h2>
            <button class="linkish" id="cities-close" type="button">Затвори</button>
        </div>
        <input id="city-search" type="search" placeholder="Търси град" autocomplete="off" aria-label="Търси град">
        <p class="faint" id="city-empty" hidden>Няма такъв град.</p>
        <div id="city-list"></div>
    </section>
    @include('partials.map-engine')
    <script src="{{ asset('map-pins.js') }}?v={{ filemtime(public_path('map-pins.js')) }}"></script>
    <script src="{{ asset('embed.js') }}?v={{ filemtime(public_path('embed.js')) }}"></script>
</body>
</html>
