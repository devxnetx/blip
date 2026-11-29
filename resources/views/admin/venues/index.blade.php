@extends('admin.layout')

@section('title', 'Клубове')

@section('content')
    <div class="page-head">
        <div>
            <h1>Клубове</h1>
            <p class="lede">Клубове и барове от Oink. {{ $venues->total() }} от {{ $total }}.</p>
        </div>
    </div>

    <form class="venue-search" method="GET" action="{{ route('admin.venues') }}">
        @if ($city !== '')
            <input type="hidden" name="city" value="{{ $city }}">
        @endif
        <input id="q" name="q" value="{{ $query }}" placeholder="Име, град или адрес" maxlength="80">
        <button type="submit">Търси</button>
    </form>

    <div class="filters">
        <a @class(['on' => $city === '']) href="{{ route('admin.venues', array_filter(['q' => $query])) }}">Всички</a>
        @foreach ($cities as $slug => $label)
            <a @class(['on' => $city === $slug]) href="{{ route('admin.venues', array_filter(['q' => $query, 'city' => $slug])) }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="card wrap">
        @if ($venues->isEmpty())
            <p>Няма такова място.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Име</th>
                        <th>Град</th>
                        <th>Адрес</th>
                        <th>Телефон</th>
                        <th>Оценка</th>
                        <th class="actions">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($venues as $venue)
                        <tr>
                            <td><a href="{{ route('admin.venues.show', $venue) }}">{{ $venue->name }}</a></td>
                            <td>{{ $venue->city ?: '—' }}</td>
                            <td>{{ $venue->address ?: '—' }}</td>
                            <td>{{ $venue->phone ?: '—' }}</td>
                            <td>{{ $venue->rating ?: '—' }}</td>
                            <td class="actions">
                                <span class="cell-actions">
                                    <a href="{{ route('admin.venues.show', $venue) }}">@include('admin.icon', ['name' => 'eye']) Преглед</a>
                                    <a href="{{ $venue->url }}" rel="noopener noreferrer" target="_blank">@include('admin.icon', ['name' => 'link']) Oink</a>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @include('admin.pager', ['page' => $venues])
@endsection
