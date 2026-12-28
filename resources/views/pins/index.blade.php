@extends('layouts.site', ['full' => true])
@include('pins.head')

@section('content')
    <div class="events-page">
        <h1>Събития в България</h1>
        <p class="events-lede">Избери град и виж какво предстои.</p>
        <input id="city-find" class="city-find" type="search" placeholder="Търси град" autocomplete="off" aria-label="Търси град">
        <div class="city-tiles" id="city-list">
            @foreach (collect($cities)->sortByDesc(fn ($row) => $row['count'] > 0) as $row)
                <a href="{{ route('pins.city', $row['slug']) }}" data-find="{{ $row['find'] }}" @class(['is-empty' => $row['count'] === 0])>
                    <strong>{{ $row['name'] }}</strong>
                    <small>{{ $row['count'] === 0 ? 'няма събития' : $row['count'].' '.($row['count'] === 1 ? 'събитие' : 'събития') }}</small>
                </a>
            @endforeach
        </div>
        <p id="city-empty" class="quiet" hidden>Няма такъв град.</p>

        @if ($soon !== [])
            <section>
                <h2 class="events-next">Скоро в страната</h2>
                <div class="events">
                    @foreach ($soon as $row)
                        @include('pins.event', ['row' => $row, 'withDay' => true])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
