@extends('layouts.site', ['full' => true])
@include('pins.head')

@php
    $stay = \App\Support\Stay22::embedUrl($pin);
    $kind = \App\Models\Category::label($pin->category);
    $series = $pin->series_key === null ? [] : array_values(array_filter($pins, fn ($row) => $row['pin']->series_key === $pin->series_key));
    $more = array_slice(array_values(array_filter($cards, fn ($row) => ! $row['pin']->is($pin) && ($pin->series_key === null || $row['pin']->series_key !== $pin->series_key))), 0, 9);
@endphp

@section('content')
    <article class="events-page event-page">
        <a class="back-link" href="{{ route('pins.city', $city['slug']) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg>Събития в {{ $city['name'] }}</a>
        <div @class(['event-hero', 'has-photo' => $pin->imageUrl()])>
            @if ($pin->imageUrl())
                <div class="hero-photo"><img src="{{ $pin->imageUrl() }}" alt="{{ $pin->message }}" fetchpriority="high"></div>
            @endif
            <div class="hero-copy">
                <header class="pin-head">
                    @if ($kind !== '' && $kind !== '—')
                        <span class="tag">{{ $kind }}</span>
                    @endif
                    <h1>{{ $pin->message }}</h1>
                </header>
                <dl class="facts">
                    <div>
                        <dt><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/></svg><span class="hp">Кога</span></dt>
                        <dd>
                            @if ($pin->starts_at)
                                <time datetime="{{ $pin->starts_at->toIso8601String() }}">{{ \App\Support\PinPage::dateLabel($pin) }}</time>
                            @endif
                            <small @class(['soon' => \App\Support\PinPage::startsSoon($pin)])>{{ \App\Support\PinPage::whenLabel($pin) }}</small>
                        </dd>
                    </div>
                    <div>
                        <dt><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 10.5c0 5-7 10.5-7 10.5s-7-5.5-7-10.5a7 7 0 0 1 14 0z"/><circle cx="12" cy="10.5" r="2.5"/></svg><span class="hp">Къде</span></dt>
                        <dd>{{ $city['name'] }}<small><a href="https://www.google.com/maps/dir/?api=1&amp;destination={{ $pin->latitude }},{{ $pin->longitude }}" target="_blank" rel="noopener nofollow">Упътване до мястото</a></small></dd>
                    </div>
                </dl>
                <a class="solid open-map" href="{{ route('map', ['pin' => $pin->id]) }}">Отвори в картата</a>
                <footer class="pin-foot">
                    <div class="share-row">
                        <button id="share-link" type="button" data-url="{{ url()->current() }}" data-title="{{ $pin->message }}">Сподели</button>
                        <button id="copy-link" type="button" data-url="{{ url()->current() }}">Копирай адреса</button>
                        <button id="report-pin" type="button" data-pin="{{ $pin->id }}">Докладвай</button>
                        <span id="reported-pin" hidden>Докладвано</span>
                    </div>
                    <p class="share-status" id="copy-status" hidden></p>
                </footer>
                @if (count($series) > 1)
                    <h2 class="about">{{ $pin->series_name }}, всички дати</h2>
                    <ul class="dates">
                        @foreach ($series as $row)
                            <li><a href="{{ $row['path'] }}" @if ($row['pin']->is($pin)) aria-current="page" @endif><time datetime="{{ $row['pin']->starts_at->toIso8601String() }}">{{ \App\Support\PinPage::dateLabel($row['pin']) }}</time>@if (mb_strtolower($row['pin']->message) !== mb_strtolower($pin->series_name))<span>{{ $row['pin']->message }}</span>@endif</a></li>
                        @endforeach
                    </ul>
                @endif
                @if (trim((string) $pin->description) !== '')
                    <h2 class="about">За събитието</h2>
                    <p class="story">{{ $pin->description }}</p>
                @endif
            </div>
        </div>

        @if ($replies->isNotEmpty())
            <section class="replies">
                <h2>Отговори</h2>
                @foreach ($replies as $reply)
                    <p>{{ $reply->message }}</p>
                @endforeach
            </section>
        @endif

        @if ($stay)
            <section class="stay" aria-label="Места за настаняване">
                <h2>Места за настаняване</h2>
                <iframe class="stay-map" src="{{ $stay }}" title="Места за настаняване" loading="lazy"></iframe>
            </section>
        @endif

        @if ($more !== [])
            <section>
                <h2 class="events-next">Още в {{ $city['name'] }}</h2>
                <div class="events">
                    @foreach ($more as $row)
                        @include('pins.event', ['row' => $row, 'withDay' => true])
                    @endforeach
                </div>
                <a class="quiet-button" href="{{ route('pins.city', $city['slug']) }}">Всички събития в {{ $city['name'] }}</a>
            </section>
        @endif
    </article>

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
@endsection
