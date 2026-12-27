@extends('layouts.site')

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/maplibre-gl/5.15.0/maplibre-gl.css') }}?v=5.15.0">
    <style>
        .board {
            display: grid;
            grid-template-columns: minmax(150px, 200px) minmax(250px, 460px) minmax(280px, 420px) minmax(260px, 1fr);
            width: 100%;
            height: 100%;
        }

        .col {
            min-width: 0;
            min-height: 0;
            overflow: auto;
            background: var(--card);
            border-right: 1px solid var(--line);
        }

        .col h1, .col h2 {
            margin: 0;
            font-size: 18px;
            letter-spacing: -0.03em;
        }

        .col-head {
            position: sticky;
            top: 0;
            z-index: 1;
            padding: 14px 14px 10px;
            background: var(--card);
            border-bottom: 1px solid var(--line);
        }

        .col-head p, .quiet { margin: 6px 0 0; color: var(--muted); font-size: 14px; }

        .city-find, .km input[type="range"] { width: 100%; }

        .city-find {
            margin-top: 10px;
            padding: 8px 10px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: var(--field);
            color: var(--ink);
            font: inherit;
            font-size: 14px;
        }

        .choice {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            padding: 11px 14px;
            border-bottom: 1px solid var(--line);
            color: inherit;
            text-decoration: none;
            font-weight: 700;
            font-size: 15px;
        }

        .choice small, .pin-row small { color: var(--muted); font-weight: 600; font-size: 13px; }

        .choice.on, .pin-row.on { background: var(--ink); color: var(--card); }
        .choice.on small, .pin-row.on small { color: var(--card); }

        .filters { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }

        .filters a {
            padding: 6px 10px;
            border-radius: 999px;
            background: var(--paper);
            color: var(--ink);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }

        .filters a.on { background: var(--ink); color: var(--card); }

        .km { margin-top: 10px; font-size: 14px; font-weight: 700; }
        .km input { margin-top: 4px; }

        .pin-row {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            border-bottom: 1px solid var(--line);
            color: inherit;
            text-decoration: none;
        }
        .pin-row img {
            width: 72px;
            height: 72px;
            flex: none;
            object-fit: cover;
            border-radius: 12px;
            background: var(--paper);
        }
        .pin-row .copy { min-width: 0; }
        .pin-row strong { display: block; font-size: 15px; line-height: 1.3; }
        .pin-row small { display: block; margin-top: 3px; }

        .pin-open { display: flex; flex-direction: column; overflow: hidden; }
        .pin-head, .pin-foot { flex: none; background: var(--card); }
        .pin-head { padding: 18px 18px 12px; border-bottom: 1px solid var(--line); }
        .pin-head h1 { font-family: "Sofia Sans", sans-serif; font-size: 32px; font-weight: 600; line-height: 1.15; }
        .pin-head .meta { margin: 8px 0 0; color: var(--muted); font-size: 14px; }
        .pin-head .date { margin: 6px 0 0; font-size: 17px; font-weight: 700; }
        .pin-body { flex: 1; min-height: 0; overflow: auto; padding: 14px 18px 18px; }
        .pin-body img { display: block; width: 100%; border-radius: 14px; background: var(--paper); }
        .pin-body .story { margin: 14px 0 0; white-space: pre-wrap; }
        .pin-foot { padding: 12px 18px 16px; border-top: 1px solid var(--line); }
        .share-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .share-row button {
            margin: 0;
            padding: 8px 14px;
            border: 1.5px solid var(--pin);
            border-radius: 999px;
            background: transparent;
            color: var(--pin);
            font: inherit;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.2;
            cursor: pointer;
        }
        .share-row button:hover { background: rgba(194, 65, 12, 0.08); }
        #reported-pin { align-self: center; color: var(--faint); font-weight: 700; }
        #pin-report-modal {
            position: fixed;
            inset: 0;
            z-index: 40;
            display: grid;
            place-items: center;
            padding: 16px;
        }
        #pin-report-modal[hidden] { display: none; }
        #pin-report-scrim {
            position: absolute;
            z-index: 0;
            inset: 0;
            border: 0;
            background: rgba(28, 27, 25, 0.46);
            cursor: pointer;
        }
        #pin-report-dialog {
            position: relative;
            z-index: 1;
            width: min(420px, 100%);
            background: var(--card);
            color: var(--ink);
            border-radius: 18px;
            padding: 20px;
        }
        #pin-notice {
            position: fixed;
            z-index: 80;
            top: 16px;
            left: 50%;
            transform: translateX(-50%);
            width: min(420px, calc(100% - 32px));
            margin: 0;
            border-radius: 14px;
            background: var(--ink);
            color: var(--card);
            padding: 12px 14px;
            text-align: center;
            font-weight: 700;
            pointer-events: none;
        }
        #pin-notice[hidden] { display: none; }
        #pin-report-dialog h2 { margin: 0; font-size: 22px; }
        #pin-report-dialog p { margin: 8px 0 0; color: var(--muted); }
        #pin-report-dialog .report-options { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; }
        #pin-report-dialog .report-options button,
        #pin-report-cancel {
            width: 100%;
            min-height: 48px;
            border-radius: 14px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }
        #pin-report-dialog .report-options button {
            border: 1.5px solid var(--line);
            background: transparent;
            color: var(--ink);
        }
        #pin-report-cancel { margin-top: 8px; border: 0; background: none; color: var(--muted); }
        .share-status { margin: 8px 0 0; color: var(--muted); font-size: 13px; }
        .detail { padding: 18px 18px 28px; }
        .detail h1, .detail h2 { font-family: "Sofia Sans", sans-serif; font-size: 32px; font-weight: 600; line-height: 1.15; }
        .open-map { display: inline-flex; margin-top: 16px; color: var(--pin); font-weight: 700; }
        .replies { margin-top: 18px; }
        .replies article { margin-top: 8px; padding: 10px 12px; border-radius: 12px; background: var(--paper); }
        .replies small { color: var(--muted); }

        .map-col { overflow: hidden; border-right: 0; background: var(--line); }
        #pin-map, .stay-map { width: 100%; height: 100%; border: 0; }

        .kostaa-icon { background: none; border: none; }
        .bubble-wrap { display: flex; flex-direction: column; align-items: center; width: 240px; }
        .bubble-card { display: flex; flex-direction: column; align-items: center; max-width: 240px; }
        .bubble {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            max-width: 240px;
            background: #1c1b19;
            color: #f6f4ef;
            border-radius: 14px;
            padding: 4px;
            box-shadow: 0 8px 18px rgba(28, 27, 25, 0.28);
        }
        .bubble img {
            width: 0;
            height: 0;
            flex: none;
            border-radius: 10px;
            object-fit: cover;
            display: block;
            background: #3a3834;
        }
        .bubble .meta {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: stretch;
            gap: 1px;
            min-width: 0;
            flex: 1 1 auto;
            align-self: flex-start;
        }
        .bubble span {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            width: 100%;
            max-height: 2.4em;
            min-height: 0;
            flex: 0 0 auto;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.2;
        }
        .bubble small { display: block; flex: none; margin: 0; padding: 0; color: #cfcabe; font-size: 11px; font-weight: 600; line-height: 1.2; }
        .bubble small.soon { color: #ff5c5c; }
        .maplibregl-map,
        .board,
        .bubble {
            font-family: "Sofia Sans", sans-serif;
        }
        .pin-head .soon, .pin-row .soon { color: #dc2626; }
        .pin-row.on .soon { color: #ff8a8a; }
        .tail {
            width: 0;
            height: 0;
            border-left: 7px solid transparent;
            border-right: 7px solid transparent;
            border-top: 8px solid #1c1b19;
        }

        @media (min-width: 801px) and (max-width: 1100px) {
            .board { grid-template-columns: minmax(140px, 180px) minmax(0, 1fr) minmax(0, 1fr); }
            .board > .map-col { display: none; }
        }

        .day {
            margin: 0;
            padding: 14px 14px 6px;
            font-size: 15px;
            letter-spacing: -0.01em;
        }

        .city-strip, .back-link { display: none; }

        @media (max-width: 800px) {
            .board { display: block; width: 100%; height: auto; }
            .board > .col { display: none; height: auto; overflow: visible; border-right: 0; background: var(--paper); }
            .board.is-cities > .cities-col,
            .board.is-list > .list-col,
            .board.is-pin > .pin-col,
            .board.is-pin > .list-col { display: block; }
            /* The event first, then the others in the city. */
            .board.is-pin { display: flex; flex-direction: column; }
            .board.is-pin > .pin-col { order: -1; }
            .is-pin .pin-row.on { display: none; }

            .col-head { position: static; padding: 20px 16px 12px; background: none; border: 0; }
            .col-head h1, .col-head h2 { font-size: 30px; font-weight: 700; line-height: 1.1; letter-spacing: -0.035em; }
            .km { display: none; }

            /* All cities, as big targets */
            .city-find { height: 50px; margin-top: 14px; padding: 0 16px; border: 0; border-radius: 16px; font-size: 17px; }
            #city-list { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; padding: 0 16px 20px; }
            .choice { flex-direction: column; justify-content: center; gap: 2px; min-height: 74px; padding: 12px 16px; border: 0; border-radius: 18px; background: var(--field); font-size: 18px; }
            .choice[hidden] { display: none; }
            .choice small { font-size: 15px; font-weight: 500; }

            /* The other cities stay one tap away */
            .city-strip {
                position: sticky;
                z-index: 20;
                top: 57px;
                display: flex;
                gap: 8px;
                padding: 10px 16px;
                overflow-x: auto;
                scrollbar-width: none;
                background: var(--paper);
            }

            .city-strip::-webkit-scrollbar { display: none; }
            .city-strip a, .filters a {
                flex: none;
                display: inline-flex;
                align-items: center;
                min-height: 40px;
                padding: 0 16px;
                border-radius: 999px;
                background: var(--field);
                color: var(--ink);
                font-size: 15px;
                font-weight: 600;
                text-decoration: none;
            }

            .city-strip a.on, .filters a.on { background: var(--ink); color: var(--card); }
            .filters { flex-wrap: nowrap; gap: 8px; margin: 12px -16px 0; padding: 0 16px; overflow-x: auto; scrollbar-width: none; }
            .filters::-webkit-scrollbar { display: none; }
            .is-pin .filters { display: none; }

            /* Events */
            .day { padding: 16px 20px 8px; font-size: 17px; }
            .pin-row { align-items: center; gap: 14px; margin: 0 12px 8px; padding: 10px; border: 0; border-radius: 20px; background: var(--field); }
            .pin-row img { width: 76px; height: 76px; border-radius: 14px; }
            .pin-row strong { display: -webkit-box; overflow: hidden; -webkit-line-clamp: 2; -webkit-box-orient: vertical; font-size: 17px; font-weight: 600; line-height: 1.22; }
            .pin-row small { margin-top: 5px; font-size: 14px; font-weight: 500; }

            /* One event */
            .back-link { display: inline-flex; align-items: center; gap: 4px; min-height: 48px; padding: 0 16px 0 10px; color: var(--ink); font-size: 16px; font-weight: 600; text-decoration: none; }
            .pin-open { overflow: visible; }
            .pin-head { padding: 0 16px 14px; border: 0; background: none; }
            .pin-head h1 { font-size: 30px; font-weight: 700; line-height: 1.1; text-wrap: balance; }
            .pin-head .meta { font-size: 17px; }
            .pin-body { overflow: visible; padding: 0 16px 16px; }
            .pin-body img { border-radius: 20px; }
            .pin-body .story { font-size: 17px; }
            .open-map { display: flex; align-items: center; justify-content: center; min-height: 52px; border-radius: 16px; background: var(--pin); color: #fff; font-size: 17px; text-decoration: none; }
            .pin-foot { padding: 0 16px 8px; border: 0; background: none; }
            .share-row button { min-height: 44px; padding: 0 16px; border: 0; background: var(--field); color: var(--ink); }
            .is-pin .list-col { margin-top: 12px; border-top: 1px solid var(--line); }
        }
    </style>
    @if ($jsonLd)
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}</script>
    @endif
@endpush

@section('content')
    @php($stay = $pin ? \App\Support\Stay22::embedUrl($pin) : null)
    <div @class(['board', 'is-list' => ! $pin && $city, 'is-cities' => ! $city, 'is-pin' => (bool) $pin])>
        <section class="col cities-col" aria-label="Градове">
            <div class="col-head">
                <h2>Градове</h2>
                <input id="city-find" class="city-find" type="search" placeholder="Търси град" autocomplete="off" aria-label="Търси град">
            </div>
            <div id="city-list">
                @foreach ($cities as $row)
                    <a class="choice {{ ($city['slug'] ?? '') === $row['slug'] ? 'on' : '' }}" href="{{ route('pins.city', $row['slug']) }}?{{ http_build_query($query) }}" data-find="{{ $row['find'] }}">
                        <span>{{ $row['name'] }}</span>
                        <small>({{ $row['count'] }})</small>
                    </a>
                @endforeach
            </div>
            <p id="city-empty" class="quiet" hidden style="padding: 12px 14px;">Няма такъв град.</p>
        </section>

        <section class="col list-col" aria-label="Пинове">
            @if ($city && ! $pin)
                <nav class="city-strip" aria-label="Други градове">
                    @foreach (collect($cities)->sortByDesc(fn ($row) => [$row['slug'] === $city['slug'], $row['count'] > 0]) as $row)
                        <a href="{{ route('pins.city', $row['slug']) }}" @class(['on' => $row['slug'] === $city['slug']])>{{ $row['name'] }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="col-head">
                @if ($pin)
                    <h2>Още в {{ $city['name'] }}</h2>
                @elseif ($city)
                    <h1>{{ $city['name'] }}</h1>
                @else
                    <h2>Пинове</h2>
                @endif
                @if ($city)
                    <form class="km" method="get" action="{{ $pin ? url()->current() : route('pins.city', $city['slug']) }}">
                        @if (request()->boolean('list'))
                            <input type="hidden" name="list" value="1">
                        @endif
                        @if ($category)
                            <input type="hidden" name="category" value="{{ $category }}">
                        @endif
                        <label for="km">Радиус <b id="km-label">{{ $km }} км</b></label>
                        <input id="km" name="km" type="range" min="1" max="30" step="1" value="{{ $km }}" aria-label="Радиус в километри">
                    </form>
                    <div class="filters">
                        <a href="{{ ($pin ? url()->current() : route('pins.city', $city['slug'])) }}?{{ http_build_query(\Illuminate\Support\Arr::except($query, 'category')) }}" @class(['on' => $category === null])>Всички</a>
                        @foreach ($listed as $slug => $name)
                            <a href="{{ ($pin ? url()->current() : route('pins.city', $city['slug'])) }}?{{ http_build_query([...$query, 'category' => $slug]) }}" @class(['on' => $category === $slug])>{{ $name }}</a>
                        @endforeach
                    </div>
                @else
                    <p>Избери град.</p>
                @endif
            </div>
            @if ($city)
                @php($day = '')
                @forelse ($pins as $row)
                    @if (\App\Support\PinPage::dayLabel($row['pin']) !== $day)
                        @php($day = \App\Support\PinPage::dayLabel($row['pin']))
                        <h3 class="day">{{ $day }}</h3>
                    @endif
                    <a class="pin-row{{ $pin && $pin->is($row['pin']) ? ' on' : '' }}" href="{{ $row['path'] }}?{{ http_build_query($query) }}"@if ($row['pin']->isAnonymous()) rel="nofollow" data-nosnippet @endif>
                        @if ($row['pin']->imageUrl())
                            <img src="{{ $row['pin']->thumbUrl() }}" alt="" width="76" height="76" loading="lazy" decoding="async">
                        @endif
                        <span class="copy">
                            <strong>{{ $row['pin']->message }}</strong>
                            <small>
                                <span @class(['soon' => \App\Support\PinPage::startsSoon($row['pin'])])>{{ \App\Support\PinPage::hourLabel($row['pin']) }}</span>
                                @foreach (array_filter([\App\Models\Category::label($row['pin']->category), \App\Support\PinPage::distanceLabel($row['meters'])], fn ($part) => $part !== '' && $part !== '—') as $part)
                                    · {{ $part }}
                                @endforeach
                            </small>
                        </span>
                    </a>
                @empty
                    <p class="quiet" style="padding: 14px;">{{ $category ? 'Няма нищо в тази категория.' : 'Няма нищо в този радиус.' }}</p>
                @endforelse
            @endif
        </section>

        <section class="col pin-col {{ $pin ? 'pin-open' : '' }}" aria-label="Пин">
            @if ($pin)
                <a class="back-link" href="{{ route('pins.city', $city['slug']) }}"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m14 6-6 6 6 6"/></svg>{{ $city['name'] }}</a>
                <header class="pin-head">
                    <h1>{{ $pin->message }}</h1>
                    <p class="meta">
                        {{ collect([\App\Models\Category::label($pin->category), $city['name'] ?? null])->filter(fn ($part) => $part !== '' && $part !== '—')->implode(' · ') }}
                        @if (\App\Support\PinPage::whenLabel($pin) !== '')
                            · <span @class(['soon' => \App\Support\PinPage::startsSoon($pin)])>{{ \App\Support\PinPage::whenLabel($pin) }}</span>
                        @endif
                    </p>
                    @if ($pin->starts_at?->isFuture())
                        <p class="date"><time datetime="{{ $pin->starts_at->toIso8601String() }}">{{ \App\Support\PinPage::dayLabel($pin) }}, {{ $pin->starts_at->copy()->timezone('Europe/Sofia')->format('H:i') }}</time></p>
                    @endif
                </header>
                <div class="pin-body">
                    @if ($pin->imageUrl())
                        <img src="{{ $pin->imageUrl() }}" alt="{{ $pin->message }}">
                    @endif
                    @if (trim((string) $pin->description) !== '')
                        <p class="story">{{ $pin->description }}</p>
                    @endif
                    @if ($replies->isNotEmpty())
                        <div class="replies">
                            <h2>Отговори</h2>
                            @foreach ($replies as $reply)
                                <article>
                                    <p>{{ $reply->message }}</p>
                                </article>
                            @endforeach
                        </div>
                    @endif
                    <a class="open-map" href="{{ route('map', ['pin' => $pin->id]) }}">Отвори в картата</a>
                </div>
                <footer class="pin-foot">
                    <div class="share-row">
                        <button id="copy-link" type="button" data-url="{{ url()->current() }}">Копирай адреса</button>
                        <button id="share-link" type="button" data-url="{{ url()->current() }}" data-title="{{ $pin->message }}">Сподели</button>
                        <button id="report-pin" type="button" data-pin="{{ $pin->id }}">Докладвай</button>
                        <span id="reported-pin" hidden>Докладвано</span>
                    </div>
                    <p class="share-status" id="copy-status" hidden></p>
                </footer>
            @else
                <div class="detail">
                    @if ($city)
                        <h2>{{ $city['name'] }}</h2>
                    @else
                        <h1>Пинове</h1>
                    @endif
                    <p class="quiet">{{ $city ? 'Избери пин от списъка.' : 'Избери град, после пин.' }}</p>
                </div>
            @endif
        </section>

        <section class="col map-col" aria-label="{{ $stay ? 'Места за настаняване' : 'Карта' }}">
            @if ($stay)
                <iframe class="stay-map" src="{{ $stay }}" title="Места за настаняване"></iframe>
            @else
            <div id="pin-map" data-lat="{{ $map['latitude'] }}" data-lng="{{ $map['longitude'] }}" data-zoom="{{ $map['zoom'] }}" data-marked="{{ $map['marked'] ? '1' : '0' }}"></div>
            @endif
            @if ($pin && ! $stay)
                <template id="pin-bubble">
                    <div class="kostaa-icon">
                        <div class="bubble-wrap">
                            <div class="bubble-card">
                                <div class="bubble">
                                    @if ($pin->imageUrl())
                                        <img src="{{ $pin->imageUrl() }}" alt="">
                                    @endif
                                    <div class="meta">
                                        <span>{{ $pin->message }}</span>
                                        @if (\App\Models\Category::label($pin->category) !== '')
                                            <small>{{ \App\Models\Category::label($pin->category) }}</small>
                                        @endif
                                        @if (\App\Support\PinPage::whenLabel($pin) !== '')
                                            <small @class(['soon' => \App\Support\PinPage::startsSoon($pin)])>{{ \App\Support\PinPage::whenLabel($pin) }}</small>
                                        @endif
                                    </div>
                                </div>
                                <div class="tail"></div>
                            </div>
                        </div>
                    </div>
                </template>
            @endif
        </section>
    </div>
    @if ($pin)
        <p id="pin-notice" hidden>Докладът е изпратен.</p>
        <div id="pin-report-modal" hidden>
            <button id="pin-report-scrim" type="button" aria-label="Затвори"></button>
            <div id="pin-report-dialog" role="dialog" aria-modal="true" aria-labelledby="pin-report-title">
                <h2 id="pin-report-title">Докладвай</h2>
                <p>Пет доклада от различни хора го махат.</p>
                <div class="report-options" id="pin-report-options">
                    <button type="button" data-reason="duplicate">Дубликат</button>
                    <button type="button" data-reason="offensive">Обидно</button>
                    <button type="button" data-reason="abusive">Злоупотреба</button>
                    <button type="button" data-reason="wrong_location">Грешно място</button>
                    <button type="button" data-reason="wrong_info">Грешна информация</button>
                </div>
                <button id="pin-report-cancel" type="button">Отказ</button>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    @if (! $stay)
        @include('partials.map-engine')
    @endif
    <script>
        const cityFind = document.getElementById('city-find');
        const cityEmpty = document.getElementById('city-empty');
        cityFind.addEventListener('input', () => {
            const needle = cityFind.value.trim().toLowerCase();
            let shown = 0;
            document.querySelectorAll('#city-list a').forEach((row) => {
                const matches = row.dataset.find.includes(needle);
                row.hidden = !matches;
                if (matches) shown += 1;
            });
            cityEmpty.hidden = shown !== 0;
        });

        const km = document.getElementById('km');
        if (km) {
            const label = document.getElementById('km-label');
            km.addEventListener('input', () => { label.textContent = km.value + ' км'; });
            km.addEventListener('change', () => km.form.submit());
        }

        const copyLink = document.getElementById('copy-link');
        const shareLink = document.getElementById('share-link');
        const copyStatus = document.getElementById('copy-status');

        async function copyText(value) {
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(value);
                    return true;
                }
            } catch (e) {}
            try {
                const area = document.createElement('textarea');
                area.value = value;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.left = '-9999px';
                document.body.append(area);
                area.select();
                const copied = document.execCommand('copy');
                area.remove();
                return copied;
            } catch (e) {
                return false;
            }
        }

        function showCopyStatus(copied, url) {
            if (!copyStatus) return;
            copyStatus.hidden = false;
            copyStatus.textContent = copied ? 'Връзката е копирана.' : url;
        }

        if (copyLink) {
            copyLink.addEventListener('click', async () => {
                showCopyStatus(await copyText(copyLink.dataset.url), copyLink.dataset.url);
            });
        }
        if (shareLink) {
            shareLink.addEventListener('click', async () => {
                const url = shareLink.dataset.url;
                if (navigator.share) {
                    try {
                        await navigator.share({ title: shareLink.dataset.title, text: shareLink.dataset.title, url });
                        return;
                    } catch (error) {
                        if (error && error.name === 'AbortError') return;
                    }
                }
                showCopyStatus(await copyText(url), url);
            });
        }

        const reportPin = document.getElementById('report-pin');
        const reportModal = document.getElementById('pin-report-modal');
        if (reportPin && reportModal) {
            const reportedPin = document.getElementById('reported-pin');
            reportPin.addEventListener('click', () => { reportModal.hidden = false; });
            document.getElementById('pin-report-cancel').addEventListener('click', () => { reportModal.hidden = true; });
            document.getElementById('pin-report-scrim').addEventListener('click', () => { reportModal.hidden = true; });
            const pinNotice = document.getElementById('pin-notice');
            let pinNoticeTimer = 0;
            const showPinNotice = (text) => {
                if (!pinNotice) return;
                pinNotice.textContent = text;
                pinNotice.hidden = false;
                clearTimeout(pinNoticeTimer);
                pinNoticeTimer = setTimeout(() => { pinNotice.hidden = true; }, 4000);
            };
            document.getElementById('pin-report-options').addEventListener('click', async (event) => {
                const choice = event.target.closest('button');
                if (!choice) return;
                reportModal.hidden = true;
                const key = 'kostaa-device-id';
                let device = '';
                try {
                    device = localStorage.getItem(key) || localStorage.getItem('blip-device-id') || '';
                } catch {
                    // A browser that blocks storage gets an id for this page only.
                }
                if (!device) {
                    // Older browsers and pages without https have no randomUUID.
                    device = crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(
                        /[018]/g,
                        (digit) => (digit ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (digit / 4)))).toString(16),
                    );
                    try { localStorage.setItem(key, device); } catch {}
                }
                try {
                    const response = await fetch('/api/pins/' + reportPin.dataset.pin + '/report', {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Device-Id': device,
                        },
                        body: JSON.stringify({ reason: choice.dataset.reason }),
                    });
                    if (!response.ok) {
                        const body = await response.json().catch(() => ({}));
                        const first = body.errors && Object.values(body.errors)[0];
                        throw new Error((Array.isArray(first) ? first[0] : first) || 'Пинът не можа да бъде докладван.');
                    }
                    const body = await response.json();
                    reportPin.hidden = true;
                    if (reportedPin) reportedPin.hidden = false;
                    showPinNotice(body.deleted ? 'Докладът е изпратен. Пинът е махнат.' : 'Докладът е изпратен.');
                } catch (error) {
                    window.alert(error instanceof TypeError
                        ? 'Няма връзка. Провери интернета и опитай пак.'
                        : (error.message || 'Пинът не можа да бъде докладван.'));
                }
            });
        }

        const spot = document.getElementById('pin-map');
        if (spot && spot.offsetParent !== null && window.maplibregl) {
        try {
        const latitude = Number(spot.dataset.lat);
        const longitude = Number(spot.dataset.lng);
        const marked = spot.dataset.marked === '1';
        const pageMap = new maplibregl.Map({
            container: spot,
            style: 'https://tiles.openfreemap.org/styles/liberty',
            center: [longitude, latitude],
            zoom: Number(spot.dataset.zoom || 12),
            pitch: 42,
            bearing: -14,
            padding: marked ? { bottom: 150 } : { bottom: 0 },
            attributionControl: true,
        });
        pageMap.addControl(new maplibregl.NavigationControl({ visualizePitch: false }), 'bottom-right');
        const bubble = document.getElementById('pin-bubble');
        if (marked && bubble) {
            const element = bubble.content.firstElementChild.cloneNode(true);
            new maplibregl.Marker({ element, anchor: 'bottom' })
                .setLngLat([longitude, latitude])
                .addTo(pageMap);
            const image = element.querySelector('.bubble img');
            const meta = element.querySelector('.bubble .meta');
            const fitPhoto = () => {
                if (!image || !meta) {
                    return;
                }
                const height = meta.offsetHeight;
                if (height > 0) {
                    image.style.width = height + 'px';
                    image.style.height = height + 'px';
                }
            };
            fitPhoto();
            if (document.fonts && document.fonts.status !== 'loaded') {
                document.fonts.ready.then(fitPhoto).catch(() => {});
            }
            pageMap.on('load', () => {
                pageMap.resize();
                fitPhoto();
            });
        } else {
            pageMap.on('load', () => pageMap.resize());
        }
        } catch {
            spot.textContent = 'Този браузър не може да покаже картата.';
            spot.style.cssText = 'display:grid;place-items:center;padding:24px;text-align:center';
        }
        }
    </script>
@endpush
