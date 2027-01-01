@php
    // A partner's list turns this page into the map on the partner's own site.
    $feed = $feed ?? null;
    $admin = auth()->check() && ! $feed;
@endphp
<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.social')
    @include('partials.umami')
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Kostaa">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @include('partials.icons')
    <link rel="stylesheet" href="{{ asset('vendor/maplibre-gl/5.15.0/maplibre-gl.css') }}?v=5.15.0" media="print" onload="this.media='all'">
    @include('partials.theme')
    @if (! $feed)
        {{-- The pins are on their way while the map engine still loads. map.js picks this answer up. --}}
        <script>
            window.KOSTAA_FIRST = (function () {
                var id = null;
                try { id = localStorage.getItem('kostaa-device-id'); } catch (e) {}
                return fetch('/api/pins?north=90&south=-90&east=180&west=-180&short=1', {
                    headers: id ? { Accept: 'application/json', 'X-Device-Id': id } : { Accept: 'application/json' }
                }).then(function (answer) { return answer.ok ? answer : null; }, function () { return null; });
            })();
        </script>
    @endif
    @css('map.css')
    @css('phone-bar.css')
</head>
<body @class(['admin' => $admin, 'is-feed' => (bool) $feed])>
    <div id="map"></div>
    <section id="map-fallback" hidden>
        <h1>Картата не може да се покаже</h1>
        <p>Този браузър не успя да зареди картата. Обнови го, включи хардуерното ускорение, или избери град, за да видиш събитията в списък.</p>
        <ul>
            @foreach ($citySlugs as $name => $slug)
                <li><a href="{{ route('pins.city', $slug) }}">{{ $name }}</a></li>
            @endforeach
        </ul>
    </section>
    {{-- One bar for every screen: the city, then the days, then the list. --}}
    <header class="map-top">
        <a class="home" href="{{ url('/') }}" aria-label="Kostaa, начало" @if ($feed) target="_blank" rel="noopener" @endif>@include('partials.logo', ['height' => 26])<span>Kostaa</span></a>
        <button class="city-pill" id="open-cities-mobile" type="button" aria-expanded="false" aria-controls="cities-modal"><span id="city-now">Избери град</span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></button>
        <div class="days is-sideways" id="days" role="group" aria-label="Кога">
            @foreach (['all' => 'Всички', 'today' => 'Днес', 'tomorrow' => 'Утре', 'weekend' => 'Уикенд', '4' => 'Тия дни', '10' => '10 дни'] as $key => $name)
                <button type="button" data-when="{{ $key }}" @class(['on' => $key === 'all']) aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}">{{ $name }}</button>
            @endforeach
        </div>
        <button class="city-pill top-search" id="open-search" type="button" aria-label="Търси"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg></button>
        <button class="city-pill top-pins" id="open-pins" type="button">{{ $feed ? 'Списък' : 'Пинове' }}</button>
    </header>
    @if ($admin)
        @include('partials.admin-dock')
    @endif
    @if ($admin)
        <div class="admin-actions">
            <button class="city-pill" id="open-composer" type="button">Нов пин</button>
            <button class="city-pill" id="open-unassigned" type="button">Без място</button>
        </div>
    @endif
    <button class="hud" id="locate" type="button" aria-label="Центрирай на моето място"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="1.4" fill="currentColor"/><path d="M12 2.5v3.5M12 18v3.5M2.5 12h3.5M18 12h3.5"/></svg></button>
    @include('partials.phone-bar', ['onMap' => true, 'active' => 'map', 'listName' => $feed ? 'Списък' : 'Събития'])
    <div id="pin-search" hidden>
        <button class="pin-search-scrim" id="pin-search-scrim" type="button" aria-label="Затвори търсенето"></button>
        <div class="pin-search-box">
            <form id="pin-search-form" role="search">
                <div class="pin-query-wrap">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                    <input id="pin-query" type="search" maxlength="120" placeholder="Търси събитие" autocomplete="off" enterkeyhint="search" aria-label="Търси събитие">
                </div>
            </form>
            <div id="pin-hits"></div>
        </div>
    </div>
    <div id="tour" hidden>
        <div id="tour-shield"></div>
        <div id="tour-hole"></div>
        <div id="tour-card" role="dialog" aria-modal="true" aria-labelledby="tour-title">
            <p id="tour-count"></p>
            <h2 id="tour-title"></h2>
            <p id="tour-text"></p>
            <button class="primary" id="tour-next" type="button">Напред</button>
        </div>
    </div>
    <button class="toast" id="toast" type="button" hidden></button>
    <p id="report-notice" hidden>Докладът е изпратен.</p>
    <button class="banner" id="banner" type="button" hidden>Картата не успя да зареди пиновете. Опитай пак.</button>
    <p class="empty" id="empty" hidden>Нищо в този изглед.</p>

    <button class="sheet-scrim" id="sheet-scrim" type="button" hidden aria-label="Затвори"></button>

    <aside class="panel" id="venue-panel" hidden>
        <div class="pin-head">
            <div class="row">
                <h2 id="venue-name"></h2>
                <button id="venue-close" type="button" aria-label="Затвори">×</button>
            </div>
            <p class="pin-meta">
                <span id="venue-open" hidden></span>
                <span id="venue-category" hidden></span>
            </p>
            @if ($admin)
                <button class="text-btn" id="open-venue-relocate" type="button">Премести</button>
            @endif
        </div>
        <div class="pin-scroll">
            <div id="venue-photos" hidden>
                <div class="venue-stage">
                    <button id="venue-main" type="button" aria-label="Отвори снимките">
                        <img id="venue-photo" alt="">
                    </button>
                    <button class="venue-shift" id="venue-prev" type="button" aria-label="Предишна снимка">‹</button>
                    <button class="venue-shift" id="venue-next" type="button" aria-label="Следваща снимка">›</button>
                </div>
                <div id="venue-thumbs"></div>
            </div>
            <p class="story" id="venue-description" hidden></p>
            @if ($admin)
                <button class="dark danger" id="delete-venue" type="button">Изтрий клуба</button>
            @endif
        </div>
        <div class="pin-foot">
            <div class="share-row">
                <button id="venue-copy" type="button">Копирай връзката към клуба</button>
                <button id="venue-share" type="button">Сподели</button>
            </div>
            <p class="faint" id="venue-copy-status" hidden></p>
        </div>
    </aside>

    <div id="venue-lightbox" hidden>
        <button class="venue-lightbox-scrim" id="venue-lightbox-close" type="button" aria-label="Затвори снимките"></button>
        <button id="venue-lightbox-x" type="button" aria-label="Затвори">×</button>
        <div class="venue-lightbox-frame">
            <img id="venue-lightbox-photo" alt="">
            <button class="venue-shift" id="venue-lightbox-prev" type="button" aria-label="Предишна снимка">‹</button>
            <button class="venue-shift" id="venue-lightbox-next" type="button" aria-label="Следваща снимка">›</button>
        </div>
        <p id="venue-lightbox-count"></p>
    </div>

    <div id="report-modal" hidden>
        <button id="report-scrim" type="button" aria-label="Затвори"></button>
        <div id="report-dialog" role="dialog" aria-modal="true" aria-labelledby="report-title">
            <h2 id="report-title">Докладвай</h2>
            <p>Пет доклада от различни хора го махат.</p>
            <div class="report-options" id="report-options">
                <button type="button" data-reason="duplicate">Дубликат</button>
                <button type="button" data-reason="offensive">Обидно</button>
                <button type="button" data-reason="abusive">Злоупотреба</button>
                <button type="button" data-reason="wrong_location">Грешно място</button>
                <button type="button" data-reason="wrong_info">Грешна информация</button>
            </div>
            <button id="report-cancel" type="button">Отказ</button>
        </div>
    </div>

    <aside class="nearby" id="browse" aria-label="Събития" hidden>
        <button class="sheet-grip" type="button" aria-label="Отвори или затвори списъка"></button>
        <div class="browse-head">
            <div>
                <h2 id="browse-title">Събития</h2>
                <p id="browse-place"></p>
            </div>
            <button class="round-btn is-wide" id="browse-zoom" type="button" hidden>Приближи</button>
            <button class="round-btn" id="browse-close" type="button" aria-label="Затвори" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg></button>
        </div>
        <div class="chips is-sideways" id="browse-categories" hidden></div>
        <div id="browse-list"></div>
    </aside>

    <aside class="panel" id="panel" aria-label="Събитие" hidden>
        <button class="sheet-grip" type="button" aria-label="Отвори или затвори подробностите"></button>
        <button class="round-btn" id="panel-close" type="button" aria-label="Затвори"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg></button>
        <div class="pin-scroll">
            <img id="panel-photo" alt="" hidden>
            <div class="pin-head">
                <span class="tag" id="panel-category" hidden></span>
                <h2 id="panel-message"></h2>
                <p class="pin-fact" id="panel-when"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/></svg><span><b id="panel-time"></b><small id="panel-soon"></small></span></p>
                <p class="pin-fact"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 10.5c0 5-7 10.5-7 10.5s-7-5.5-7-10.5a7 7 0 0 1 14 0z"/><circle cx="12" cy="10.5" r="2.5"/></svg><span><b id="panel-city"></b><small><a id="panel-route" target="_blank" rel="noopener">Упътване до мястото</a></small></span></p>
                @if ($admin)
                    <button class="text-btn" id="open-relocate" type="button">Премести</button>
                @endif
            </div>
            @if ($feed)
                <p id="panel-price" hidden></p>
            @endif
            <div class="panel-dates" id="panel-dates" hidden></div>
            <p class="story" id="panel-description" hidden></p>
            @if ($admin)
                <button class="dark" id="ban-device" type="button">Забрани устройството</button>
                <button class="dark danger" id="delete-pin" type="button">Изтрий пина</button>
            @endif
            <div id="panel-replies"></div>
            <p class="faint" id="panel-reply-error" hidden></p>
            <p id="panel-sent" hidden>Отговорът е изпратен.</p>
            <form id="reply-form">
                <textarea id="reply-text" maxlength="200" placeholder="Имаш право само на 1 отговор"></textarea>
                <label class="check">
                    <input id="reply-private" type="checkbox">
                    <span>Видимо само за автора на пина</span>
                </label>
                <p class="count-line" id="reply-count">0/200</p>
                <button class="primary" id="reply-send" type="submit">Изпрати отговор</button>
                <p class="faint" id="reply-form-error" hidden></p>
            </form>
            <button class="dark" id="remove" type="button">Махни пина</button>
        </div>
        <div class="pin-foot">
            @if ($feed)
                <a class="feed-action" id="panel-action" target="_blank" rel="noopener" hidden></a>
            @endif
            <div class="share-row">
                <button id="share-link" type="button">Сподели</button>
                <button id="copy-link" type="button">Копирай адреса</button>
                <button id="report" type="button">Докладвай</button>
                <span id="reported" hidden>Докладвано</span>
            </div>
            <p class="faint" id="copy-status" hidden></p>
        </div>
    </aside>

    @if ($admin)
        <section class="relocate" id="relocate" hidden>
            <div class="row">
                <h2>Премести</h2>
                <button class="linkish" id="relocate-close" type="button">Затвори</button>
            </div>
            <form id="relocate-form">
                <p class="relocate-city" id="relocate-city">Стара Загора,</p>
                <input id="relocate-address" type="text" maxlength="180" placeholder="Улица и номер" autocomplete="off" aria-label="Улица и номер">
                <button class="primary" type="submit">Запиши адреса</button>
                <button class="dark" id="relocate-pick" type="button">Избери на картата</button>
                <p class="faint" id="relocate-error" hidden></p>
            </form>
        </section>
    @endif

    <section class="nearby" id="cities-modal" aria-label="Градове" hidden>
        <input id="city-search" type="search" placeholder="Търси град" autocomplete="off" aria-label="Търси град">
        <p class="faint" id="city-empty" hidden>Няма такъв град.</p>
        <div id="city-list"></div>
    </section>

    @if ($admin)
        <section class="nearby" id="composer" hidden>
            <div class="row">
                <h2>Нов пин</h2>
                <button class="linkish" id="composer-close" type="button">Затвори</button>
            </div>
            <p class="muted">Пиновете от телефона си остават. Този пин се пуска от администратор.</p>
            <form id="admin-pin-form">
                <textarea id="pin-message" maxlength="80" placeholder="Кратко съобщение"></textarea>
                <p class="count-line" id="pin-count">0/80</p>
                <p class="kicker">Категория</p>
                <div class="filters" id="composer-categories">
                    @foreach ($listedCategories as $slug => $name)
                        <button type="button" @class(['on' => $slug === $defaultCategory]) data-category="{{ $slug }}">{{ $name }}</button>
                    @endforeach
                </div>
                <p class="kicker">Кога</p>
                <div class="filters" id="composer-when">
                    <button type="button" class="on" data-when="normal">Сега</button>
                    <button type="button" data-when="upcoming">Предстоящо</button>
                </div>
                <div class="range" id="pin-range" hidden>
                    <label class="when" for="pin-start">От
                        <input class="when" id="pin-start" type="datetime-local">
                    </label>
                    <label class="when" for="pin-end">До
                        <input class="when" id="pin-end" type="datetime-local">
                    </label>
                    <p class="faint">Вижда се веднага. Стои от началото до края.</p>
                </div>
                <div id="composer-durations">
                    <p class="kicker">Продължителност</p>
                    <div class="filters">
                        <button type="button" data-duration="5m">5 мин</button>
                        <button type="button" class="on" data-duration="1h">1 час</button>
                        <button type="button" data-duration="24h">24 часа</button>
                    </div>
                </div>
                <input id="pin-category" type="hidden" value="{{ $defaultCategory }}">
                <input id="pin-kind" type="hidden" value="normal">
                <input id="pin-duration" type="hidden" value="1h">
                <input id="pin-lat" type="hidden">
                <input id="pin-lng" type="hidden">
                <p id="pin-spot">Няма избрано място.</p>
                <button class="dark" id="pick-spot" type="button">Избери на картата</button>
                <button class="primary" id="pin-send" type="submit">Пусни пин</button>
                <p class="faint" id="pin-error" hidden></p>
            </form>
        </section>

        <section class="nearby" id="unassigned" hidden>
            <div class="row">
                <h2>Без място</h2>
                <button class="linkish" id="unassigned-close" type="button">Затвори</button>
            </div>
            <p class="muted" id="unassigned-hint">Избери събитие, после кликни върху картата.</p>
            <ul id="unassigned-list"></ul>
            <p class="faint" id="unassigned-error" hidden></p>
        </section>
    @endif

    {{-- Phone app suggestion is off for now. Uncomment this block later.
    <aside class="install" id="install" hidden>
        @if (config('blip.app_store_url') || config('blip.play_store_url'))
            <p>Има приложение за телефона. Може и да добавиш тази страница на началния екран.</p>
            <div class="row">
                @if (config('blip.app_store_url'))
                    <a href="{{ config('blip.app_store_url') }}" rel="noopener">Expo за iPhone</a>
                @endif
                @if (config('blip.play_store_url'))
                    <a href="{{ config('blip.play_store_url') }}" rel="noopener">APK за Android</a>
                @endif
            </div>
        @else
            <p>Добави Kostaa на началния екран и я отваряй като приложение.</p>
        @endif
        <p class="faint" id="install-hint" hidden>На iPhone: бутонът Сподели, после „Добави към началния екран“.</p>
        <div class="row">
            <button id="install-go" type="button">Добави</button>
            <button id="install-close" type="button">Не сега</button>
        </div>
    </aside>
    --}}

    @if ($feed)
        <script>window.KOSTAA_FEED = @json($feed, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);</script>
    @endif
    <script>window.KOSTAA_CATEGORIES = @json($categories, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);</script>
    <script>window.KOSTAA_CITY_SLUGS = @json($citySlugs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);</script>
    <script src="{{ asset('map-style.js') }}?v={{ filemtime(public_path('map-style.js')) }}"></script>
    @include('partials.map-engine')
    <script src="{{ asset('map-pins.js') }}?v={{ filemtime(public_path('map-pins.js')) }}"></script>
    @foreach (['clusters.js', 'map-cards.js', 'sheet.js', 'map-browse.js'] as $script)
        <script src="{{ asset($script) }}?v={{ filemtime(public_path($script)) }}"></script>
    @endforeach
    <script src="{{ asset('map.js') }}?v={{ filemtime(public_path('map.js')) }}"></script>
</body>
</html>
