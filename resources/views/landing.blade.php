<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.social')
    @include('partials.icons')
    @include('partials.umami')
    @include('partials.theme')
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'WebSite', 'name' => 'Kostaa', 'url' => url('/').'/', 'inLanguage' => 'bg'],
            ['@type' => 'Organization', 'name' => 'Kostaa', 'url' => url('/').'/', 'logo' => asset('brand/app-icon-512.png')],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    <style>
        * { box-sizing: border-box; }

        html, body { height: 100%; }

        body {
            margin: 0;
            color: var(--ink);
            font-family: "Sofia Sans", sans-serif;
            font-size: 17px;
            line-height: 1.5;
            background: #242528;
        }

        /* The map behind the page: streets, blocks, a park and a river, in the colours of the real map. */
        .map-bg {
            --land: #242528; --street: #3b3d43; --thin: #2e3034; --name: #a5a7b0;
            position: fixed;
            inset: 0;
            z-index: 0;
            background:
                repeating-linear-gradient(90deg, transparent 0 92px, var(--thin) 92px 97px),
                repeating-linear-gradient(0deg, transparent 0 74px, var(--thin) 74px 79px),
                var(--land);
        }

        html[data-theme="light"] .map-bg { --land: #eceef0; --street: #ffffff; --thin: #f8f8f9; --name: #64676f; }

        .street { position: absolute; background: var(--street); }
        .street.h { left: 0; right: 0; height: 22px; }
        .street.v { top: 0; bottom: 0; width: 22px; }
        .h1 { top: 28%; }
        .h2 { top: 64%; }
        .v1 { left: 24%; }
        .v2 { left: 57%; }

        .street span {
            position: absolute;
            color: var(--name);
            font-size: 11px;
            font-weight: 600;
            line-height: 1;
            white-space: nowrap;
        }

        .street.h span { top: 50%; transform: translate(-50%, -50%); }
        .street.h .n1 { left: 12%; }
        .street.h .n2 { left: 40%; }
        .street.h .n3 { left: 78%; }

        .street.v span {
            left: 50%;
            writing-mode: vertical-rl;
            transform: translateX(-50%);
        }

        .street.v .n1 { top: 5%; }
        .street.v .n2 { top: 42%; }
        .street.v .n3 { top: 76%; }

        .rain {
            position: fixed;
            inset: 0;
            z-index: 1;
            overflow: hidden;
            pointer-events: none;
        }

        a.drop {
            position: absolute;
            top: 0;
            left: 0;
            width: 260px;
            opacity: 0;
            color: inherit;
            text-decoration: none;
            pointer-events: auto;
            cursor: pointer;
            will-change: transform;
        }

        .rain.on a.drop {
            opacity: 1;
            animation-name: fall;
            animation-timing-function: linear;
            animation-iteration-count: infinite;
        }

        @keyframes fall {
            from { transform: translate3d(0, -42vh, 0); }
            to { transform: translate3d(var(--drift, 0px), 128vh, 0); }
        }

        .lane {
            position: absolute;
            top: 0;
            opacity: 0;
            transition: opacity 0.6s ease;
            will-change: transform;
        }

        .rain.on .lane { opacity: 1; animation: lane linear infinite; }

        @keyframes lane {
            from { transform: translate3d(-50%, -50%, 0); }
            to { transform: translate3d(-50%, 0, 0); }
        }

        .photo-pin {
            position: relative;
            display: block;
            width: 62px;
            height: 72px;
            border: 3px solid #fff;
            border-radius: 15px;
            background: var(--fill);
            box-shadow: var(--shadow);
            transform: rotate(var(--tilt, 0deg));
            pointer-events: auto;
        }

        .photo-pin.is-waiting { visibility: hidden; }
        .photo-pin img { display: block; width: 100%; height: 100%; border-radius: 12px; object-fit: cover; }

        .bubble {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            background: var(--card);
            color: var(--ink);
            border-radius: 14px;
            padding: 4px;
            box-shadow: inset 0 0 0 1px var(--edge), var(--shadow);
        }

        .bubble img {
            width: 72px;
            height: 72px;
            flex: none;
            border-radius: 10px;
            object-fit: cover;
            display: block;
            background: var(--fill);
        }

        .bubble .meta { min-width: 0; padding: 4px 8px 4px 2px; }
        .bubble .meta:first-child { padding: 10px 14px; }

        .bubble,
        .bubble strong,
        .bubble em {
            font-family: "Sofia Sans", sans-serif;
        }

        .bubble strong {
            display: block;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.3;
        }

        .bubble em {
            display: block;
            margin-top: 2px;
            color: var(--muted);
            font-size: 12px;
            font-style: normal;
        }

        .center {
            position: relative;
            z-index: 5;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 48px 20px 64px;
            text-align: center;
            pointer-events: none;
        }

        .hero-pin {
            position: relative;
            width: min(400px, 100%);
            padding: 22px 22px 20px;
            border-radius: 18px;
            background: var(--card);
            box-shadow: var(--shadow);
            pointer-events: auto;
        }

        .hero-pin:after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: -11px;
            margin-left: -11px;
            border-left: 11px solid transparent;
            border-right: 11px solid transparent;
            border-top: 12px solid var(--card);
        }

        h1 {
            margin: 0;
            font-family: "Sofia Sans", sans-serif;
            font-size: clamp(26px, 3vw, 34px);
            font-weight: 600;
            letter-spacing: -0.03em;
            line-height: 1.15;
        }

        .lede {
            margin: 10px auto 0;
            max-width: 36ch;
            color: var(--muted);
            font-size: 14px;
        }

        .cities {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 6px;
            margin-top: 14px;
        }

        .cities a {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            height: 36px;
            padding: 0 12px;
            border-radius: 999px;
            background: var(--fill);
            color: var(--ink);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        .cities small { color: var(--muted); font-size: 12px; font-weight: 500; }

        .next { display: grid; gap: 2px; margin-top: 12px; text-align: left; }

        .next a {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            padding: 5px;
            border-radius: 12px;
            color: inherit;
            text-decoration: none;
        }

        .next a:hover { background: var(--fill); }
        .next img { flex: none; width: 44px; height: 44px; border-radius: 10px; object-fit: cover; background: var(--fill); }
        .next span { min-width: 0; line-height: 1.3; }

        .next strong,
        .next small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .next strong { font-size: 15px; font-weight: 600; }
        .next small { color: var(--muted); font-size: 13px; }

        .note-line { margin: 12px 0 0; color: var(--muted); font-size: 13px; line-height: 1.4; }

        .stores {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            margin-top: 16px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            height: 44px;
            padding: 0 12px 0 10px;
            border: 1px solid #555;
            border-radius: 8px;
            background: var(--fill);
            color: var(--ink);
            text-decoration: none;
            text-align: left;
        }

        .badge svg { width: 22px; height: 22px; flex: none; }

        .badge small {
            display: block;
            font-size: 8px;
            font-weight: 500;
            letter-spacing: 0.04em;
            line-height: 1;
            text-transform: uppercase;
        }

        .badge b {
            display: block;
            margin-top: 1px;
            font-size: 15px;
            font-weight: 600;
            letter-spacing: -0.03em;
            line-height: 1.05;
        }

        .hero-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
        }

        .discord-link,
        .pins-link,
        .view-map {
            display: flex;
            flex: 1;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 46px;
            border-radius: 999px;
            background: var(--fill);
            color: var(--ink);
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
        }

        .discord-link svg,
        .pins-link svg,
        .view-map svg {
            width: 16px;
            height: 16px;
            flex: none;
        }

        .discord-link {
            flex: none;
            width: 46px;
        }

        .discord-link svg { width: 20px; height: 20px; }

        .view-map {
            background: var(--solid);
            color: var(--on-solid);
        }

        .legal-links {
            display: flex;
            justify-content: center;
            gap: 16px;
            margin: 12px 0 0;
        }

        .legal-links a:hover { color: var(--ink); }

        .legal-links a {
            color: var(--muted);
            font-size: 14px;
            text-decoration: none;
        }

        @media (pointer: coarse) {
            .legal-links { margin-top: 4px; }
            .legal-links a { padding: 8px 0; }
        }

        @media (max-width: 700px) {
            body { overflow-x: hidden; }
            .center { padding: 56px 14px 48px; }
            h1 { font-size: 26px; }
            .lede { font-size: 16px; }
            .hero-actions > a { height: 48px; white-space: nowrap; }
            .hero-actions .view-map { flex-grow: 1.35; }
            .discord-link { width: 48px; }
            .street span { font-size: 10px; }
            .street .n1, .street .n3 { display: none; }
            .street.h .n2 { left: calc(57% + 30px); transform: translateY(-50%); }
            .street.v .n2 { top: 6%; }
            .badge { height: 40px; padding-right: 10px; }
            .badge b { font-size: 13px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .rain.on a.drop {
                animation: none;
                opacity: 1;
                top: var(--rest, 12%);
            }
            .rain.on .lane { animation: none; transform: translate3d(-50%, 0, 0); }
        }
    </style>
</head>
<body>
    <div class="map-bg" aria-hidden="true">
        <div class="street h h1">
            <span class="n1">бул. Цар Симеон Велики</span>
            <span class="n2">бул. Цар Симеон Велики</span>
            <span class="n3">бул. Цар Симеон Велики</span>
        </div>
        <div class="street h h2">
            <span class="n1">ул. Генерал Столетов</span>
            <span class="n2">ул. Генерал Столетов</span>
            <span class="n3">ул. Генерал Столетов</span>
        </div>
        <div class="street v v1">
            <span class="n1">бул. Руски</span>
            <span class="n2">бул. Руски</span>
            <span class="n3">бул. Руски</span>
        </div>
        <div class="street v v2">
            <span class="n1">ул. Св. Княз Борис</span>
            <span class="n2">ул. Св. Княз Борис</span>
            <span class="n3">ул. Св. Княз Борис</span>
        </div>
    </div>
    <div id="rain" class="rain"></div>
    <main class="center">
        <div class="hero-pin">
            <h1>Какво има в твоя град тази седмица?</h1>
            <p class="lede">Концерти, театър, спорт и изложби на една карта. Избери град и виж какво предстои.</p>
            <nav class="cities" aria-label="Градове">
                @foreach ($topCities as $row)
                <a href="{{ route('pins.city', $row['slug']) }}">{{ $row['name'] }} <small>{{ $row['count'] }}</small></a>
                @endforeach
                <a href="{{ route('pins') }}">{{ $topCities === [] ? 'Избери град' : 'Още градове' }}</a>
            </nav>
            @if ($soon !== [])
            <div class="next" aria-label="Предстои" role="group">
                @foreach ($soon as $row)
                <a href="{{ $row['path'] }}">
                    <img src="{{ $row['pin']->thumbUrl() }}" alt="" width="44" height="44" decoding="async">
                    <span><strong>{{ $row['pin']->title() }}</strong><small>{{ \App\Support\PinPage::dayLabel($row['pin']) }}, {{ \App\Support\PinPage::hourLabel($row['pin']) }}, {{ $row['city'] }}</small></span>
                </a>
                @endforeach
            </div>
            @endif
            @if ($appStoreUrl || $playStoreUrl)
            <div class="stores">
                @if ($appStoreUrl)
                <a class="badge" href="{{ $appStoreUrl }}" rel="noopener">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M16.4 12.7c0-2.2 1.8-3.2 1.9-3.3-1-1.5-2.6-1.7-3.2-1.7-1.3-.1-2.6.8-3.3.8s-1.7-.8-2.9-.8c-1.5 0-2.8.9-3.6 2.2-1.5 2.7-.4 6.6 1.1 8.8.7 1.1 1.6 2.3 2.7 2.2 1.1 0 1.5-.7 2.8-.7s1.7.7 2.9.7 1.9-1.1 2.6-2.2c.8-1.2 1.2-2.3 1.2-2.4-.1 0-2.2-.9-2.2-3.6zM14.6 6.4c.6-.7 1-1.7.9-2.7-1 .1-2.1.6-2.8 1.4-.6.7-1.1 1.7-.9 2.6 1 .1 2.1-.5 2.8-1.3z"/></svg>
                    <span><small>Download on the</small><b>App Store</b></span>
                </a>
                @endif
                @if ($playStoreUrl)
                <a class="badge" href="{{ $playStoreUrl }}" rel="noopener">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#34a853" d="M3.5 20.5 13.2 12 3.5 3.5z"/><path fill="#fbbc04" d="m13.2 12 2.6 2.2-9.4 5.4z"/><path fill="#ea4335" d="M15.8 9.8 13.2 12 3.5 3.5l9.4 5.4z"/><path fill="#4285f4" d="M20.2 10.7c.7.4.7 1.2 0 1.6l-3.4 2-2.6-2.3 2.6-2.3z"/></svg>
                    <span><small>Get it on</small><b>Google Play</b></span>
                </a>
                @endif
            </div>
            @endif
            <div class="hero-actions">
                <a class="discord-link" href="{{ \App\Support\SiteLinks::DISCORD }}" target="_blank" rel="noopener noreferrer" aria-label="Discord"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M19.27 5.33A17.4 17.4 0 0 0 15 4a.1.1 0 0 0-.1.05c-.18.33-.39.76-.53 1.09a16.1 16.1 0 0 0-4.74 0c-.14-.34-.36-.76-.54-1.09A.1.1 0 0 0 9 4a17.4 17.4 0 0 0-4.27 1.33.09.09 0 0 0-.04.03C2.2 9.05 1.5 12.67 1.84 16.24c0 .03.02.06.05.07 1.8 1.32 3.53 2.12 5.24 2.65a.1.1 0 0 0 .11-.04c.4-.55.76-1.13 1.07-1.74a.1.1 0 0 0-.05-.14 11.2 11.2 0 0 1-1.53-.73.1.1 0 0 1-.01-.17c.1-.08.2-.16.3-.24a.1.1 0 0 1 .1-.01c3.2 1.46 6.66 1.46 9.82 0a.1.1 0 0 1 .1.01c.1.08.2.16.3.24a.1.1 0 0 1-.01.17c-.49.28-1 .52-1.53.73a.1.1 0 0 0-.05.14c.32.61.68 1.19 1.07 1.74a.1.1 0 0 0 .11.04c1.72-.53 3.45-1.33 5.24-2.65a.1.1 0 0 0 .05-.07c.41-4.2-.69-7.79-2.9-10.88a.08.08 0 0 0-.04-.03zM8.52 14.1c-.96 0-1.75-.88-1.75-1.96s.77-1.96 1.75-1.96 1.76.88 1.75 1.96c0 1.08-.77 1.96-1.75 1.96zm6.96 0c-.96 0-1.75-.88-1.75-1.96s.78-1.96 1.75-1.96 1.75.88 1.75 1.96c.01 1.08-.78 1.96-1.75 1.96z"/></svg></a>
                    <a class="pins-link" href="{{ route('pins') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>Събития</a>
                <a class="view-map" href="{{ route('map') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>Виж картата</a>
            </div>
            <p class="note-line">В приложението можеш да оставиш и кратка бележка там, където стоиш. Тя изчезва сама.</p>
            <p class="legal-links">
                <a href="{{ route('privacy') }}">Поверителност</a>
                <a href="{{ route('terms') }}">Условия за ползване</a>
            </p>
        </div>
    </main>
    <script>
        const categories = @json($categories, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        const rain = document.getElementById('rain');

        function timeAgo(createdAt) {
            const ms = Date.now() - new Date(createdAt).getTime();
            if (!Number.isFinite(ms) || ms < 45000) return 'Току-що';
            const minutes = Math.floor(ms / 60000);
            if (minutes < 60) return minutes === 1 ? 'преди 1 мин' : 'преди ' + minutes + ' мин';
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return hours === 1 ? 'преди 1 час' : 'преди ' + hours + ' часа';
            const days = Math.floor(hours / 24);
            return days === 1 ? 'преди 1 ден' : 'преди ' + days + ' дни';
        }

        function upcomingLabel(pin) {
            if (!pin || pin.kind !== 'upcoming' || !pin.starts_at) return '';
            const date = new Date(pin.starts_at);
            const now = Date.now();
            const ms = date.getTime() - now;
            if (!Number.isFinite(ms) || ms <= 0) return '';
            const partsOf = (value) => new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Europe/Sofia',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                hourCycle: 'h23',
            }).formatToParts(value);
            const piece = (parts, type) => {
                const value = (parts.find((part) => part.type === type) || {}).value || '';
                return type === 'hour' && value === '24' ? '00' : value;
            };
            const startParts = partsOf(date);
            const nowParts = partsOf(new Date(now));
            const startKey = piece(startParts, 'year') + '-' + piece(startParts, 'month') + '-' + piece(startParts, 'day');
            const nowKey = piece(nowParts, 'year') + '-' + piece(nowParts, 'month') + '-' + piece(nowParts, 'day');
            if (startKey === nowKey) {
                const minutes = Math.max(1, Math.round(ms / 60000));
                if (minutes < 60) return 'след ' + minutes + ' мин';
                const hours = Math.max(1, Math.round(minutes / 60));
                return 'след ' + hours + (hours === 1 ? ' час' : ' часа');
            }
            const hour = piece(startParts, 'hour');
            const minute = piece(startParts, 'minute');
            if (!hour || !minute) return '';
            const clock = hour + ':' + minute;
            const days = Math.round((Date.parse(startKey + 'T00:00:00Z') - Date.parse(nowKey + 'T00:00:00Z')) / 86400000);
            const at = clock === '00:00' ? '' : ' в ' + clock;
            if (days <= 1) return 'утре' + at;
            return 'след ' + days + ' дни' + at;
        }

        function meta(pin) {
            return [pin.category === 'event' ? '' : categories[pin.category] || '', upcomingLabel(pin) || timeAgo(pin.created_at)].filter(Boolean).join(', ');
        }

        function bubble(pin) {
            const card = document.createElement('div');
            card.className = 'bubble';
            if (pin.image_url) {
                const img = document.createElement('img');
                img.alt = '';
                img.decoding = 'async';
                img.width = 72;
                img.height = 72;
                img.src = pin.thumb_url || pin.image_url;
                card.appendChild(img);
            }
            const info = document.createElement('div');
            info.className = 'meta';
            const title = document.createElement('strong');
            title.textContent = pin.message || '';
            const note = document.createElement('em');
            note.textContent = meta(pin);
            info.append(title, note);
            card.append(info);
            return card;
        }

        // A card shows itself when its photo is here, never as an empty frame.
        function photoCard(pin) {
            const card = document.createElement('a');
            card.className = 'photo-pin is-waiting';
            card.href = '/map?pin=' + encodeURIComponent(pin.id);
            card.setAttribute('aria-label', pin.message || '');
            const image = document.createElement('img');
            image.alt = '';
            image.decoding = 'async';
            image.width = 56;
            image.height = 66;
            image.onload = () => card.classList.remove('is-waiting');
            // A small photo that is not there gives way to the full one, once.
            image.onerror = () => {
                image.onerror = null;
                if (pin.thumb_url && pin.image_url) {
                    image.src = pin.image_url;
                }
            };
            image.src = pin.thumb_url || pin.image_url;
            card.append(image);
            return card;
        }

        function lanePart(pins, index) {
            const part = document.createElement('div');
            pins.forEach((pin, at) => {
                const card = photoCard(pin);
                card.style.marginTop = (52 + ((index * 5 + at * 3) % 7) * 14) + 'px';
                card.style.setProperty('--tilt', (((index + at) % 5) - 2) * 2.5 + 'deg');
                part.append(card);
            });
            return part;
        }

        // A phone has no room for falling texts. It gets the photo cards of the map, in lanes that never cross.
        // Each lane is one moving layer, so 40 cards cost the phone as little as 5.
        function startPhoneRain(pins) {
            // A tour in several cities has one poster, so it falls once.
            const names = new Set();
            const cards = pins.filter((pin) => {
                const name = String(pin.message || '').toLowerCase().split(/\s[-–|]\s|,/)[0].trim().split(/\s+/).slice(0, 2).join(' ');
                if (!(pin.thumb_url || pin.image_url) || names.has(name)) {
                    return false;
                }
                names.add(name);
                return true;
            });
            if (cards.length < 5) {
                return;
            }
            const width = window.innerWidth;
            // Never more lanes than cards, so every lane has something to repeat.
            const count = Math.min(cards.length, Math.max(4, Math.round(width / 84)));
            for (let index = 0; index < count; index += 1) {
                const own = cards.filter((_, at) => at % count === index);
                while (own.length * 150 < window.innerHeight + 200) {
                    own.push(...own);
                }
                const lane = document.createElement('div');
                lane.className = 'lane';
                lane.style.left = ((index + 0.5) * 100 / count) + '%';
                const half = lanePart(own.slice(0, 12), index);
                const copy = lanePart(own.slice(0, 12), index);
                copy.setAttribute('aria-hidden', 'true');
                copy.querySelectorAll('a').forEach((link) => { link.tabIndex = -1; });
                lane.append(half, copy);
                rain.append(lane);
                // The same speed on every screen: 26 to 38 pixels a second.
                const seconds = half.offsetHeight / (26 + (index * 5) % 13);
                lane.style.animationDuration = seconds.toFixed(1) + 's';
                lane.style.animationDelay = (-seconds * ((index * 0.37) % 1)).toFixed(1) + 's';
            }
        }

        function startRain(pins) {
            if (!pins.length) {
                return;
            }
            if (window.matchMedia('(max-width: 700px)').matches) {
                startPhoneRain(pins);
                return;
            }
            // Each column falls at one speed with an even gap, so two cards never cover each other.
            const columns = Math.max(3, Math.min(7, Math.floor(window.innerWidth / 290)));
            const shown = pins.slice(0, columns * 4);
            shown.forEach((pin, index) => {
                const column = index % columns;
                const place = Math.floor(index / columns);
                const inColumn = Math.ceil((shown.length - column) / columns);
                const duration = 40 + (column * 7) % 15;
                const drop = document.createElement('a');
                drop.className = 'drop';
                drop.href = '/map?pin=' + encodeURIComponent(pin.id);
                drop.style.left = 'calc(' + ((column + 0.5) * 100 / columns) + '% - 130px)';
                drop.style.animationDuration = duration + 's';
                drop.style.animationDelay = (-duration * (place / inColumn + (column * 0.37) % 1)).toFixed(2) + 's';
                drop.style.setProperty('--rest', (4 + place * 25 + column * 3) + '%');
                drop.appendChild(bubble(pin));
                rain.appendChild(drop);
            });
        }

        async function load() {
            const response = await fetch('/api/pins/latest?limit=40&short=1', {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('latest');
            const data = await response.json();
            return Array.isArray(data.pins) ? data.pins : [];
        }

        load().then((pins) => {
            startRain(pins);
            rain.classList.add('on');
        }).catch(() => {});
    </script>
</body>
</html>
