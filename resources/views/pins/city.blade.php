@extends('layouts.site', ['full' => true])
@include('pins.head')

@php
    $total = count($cards);
    $totalText = $total.' '.($total === 1 ? 'събитие' : 'събития');
    $kinds = collect($cards)->countBy(fn ($row) => $row['pin']->category)
        ->filter(fn ($count, $slug) => ! in_array(\App\Models\Category::label($slug), ['', '—'], true))->sortDesc();
    $groups = collect($cards)->groupBy(fn ($row) => \App\Support\PinPage::dayLabel($row['pin']));
    $first = true;
@endphp

@section('content')
    <div class="events-page">
        @if ($ended)
            <p class="ended"><strong>Това събитие приключи.</strong> Ето какво предстои в {{ $city['name'] }}.</p>
        @endif
        <div class="events-top">
            <details class="city-pick" id="city-pick">
                <summary><h1>Събития в {{ $city['name'] }}</h1><svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                <nav aria-label="Други градове">
                    @foreach (collect($cities)->sortByDesc(fn ($row) => $row['count'] > 0) as $row)
                        <a href="{{ route('pins.city', $row['slug']) }}" @if ($row['slug'] === $city['slug']) aria-current="page" @endif>{{ $row['name'] }}<small>{{ $row['count'] ?: '' }}</small></a>
                    @endforeach
                </nav>
            </details>
            <a class="to-map" href="{{ route('map', ['city' => $city['slug']]) }}"><svg class="nav-icon" aria-hidden="true"><use href="#nav-map"></use></svg>На картата</a>
        </div>

        @if ($total === 0)
            <div class="nothing">
                <p>Още няма събития в {{ $city['name'] }}.</p>
                <a class="solid" href="{{ route('pins') }}">Избери друг град</a>
            </div>
        @else
            <div class="day-strip" id="day-strip" role="group" aria-label="Ден">
                <button type="button" data-day="all" data-title="Всички дни" aria-pressed="true"><small>Дни</small><b>Всички</b></button>
                @foreach (\App\Support\PinPage::days($pins) as $day)
                    <button type="button" data-day="{{ $day['day'] }}" data-title="{{ $day['title'] }}" aria-label="{{ $day['title'] }}" aria-pressed="false" @disabled($day['count'] === 0)><small>{{ $day['short'] }}</small><b>{{ $day['number'] }}</b></button>
                @endforeach
            </div>

            <section class="sheet" aria-labelledby="list-title">
                <header class="sheet-head">
                    <button type="button" id="day-back" aria-label="Предишен ден" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg></button>
                    <div><h2 id="list-title">Всички дни</h2><p id="list-count" aria-live="polite">{{ $totalText }}</p></div>
                    <button type="button" id="day-next" aria-label="Следващ ден"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9.5 6 6 6-6 6"/></svg></button>
                </header>
                @if ($kinds->count() > 1)
                    <div class="kind-chips" id="kind-chips" role="group" aria-label="Вид">
                        <button type="button" data-kind="" aria-pressed="true">Всички <small>{{ $total }}</small></button>
                        @foreach ($kinds as $slug => $count)
                            <button type="button" data-kind="{{ $slug }}" aria-pressed="false">{{ \App\Models\Category::label($slug) }} <small>{{ $count }}</small></button>
                        @endforeach
                    </div>
                @endif
                <div id="event-list">
                    @foreach ($groups as $label => $rows)
                        <div class="event-day">
                            <h3>{{ $label }}</h3>
                            <div class="events">
                                @foreach ($rows as $row)
                                    @include('pins.event', ['row' => $row, 'eager' => $first && $loop->index < 4])
                                @endforeach
                            </div>
                        </div>
                        @php($first = false)
                    @endforeach
                </div>
                <div class="nothing" id="list-empty" hidden>
                    <p>Няма такива събития за този ден.</p>
                    <button class="solid" type="button" id="list-reset">Покажи всички</button>
                </div>
            </section>
        @endif
    </div>
@endsection
