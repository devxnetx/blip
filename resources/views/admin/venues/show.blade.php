@extends('admin.layout')

@section('title', $venue->name)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $venue->name }}</h1>
            <p class="lede">
                {{ $venue->categoryLabel() ?: 'Клуб' }}
                @if ($venue->city)
                    · {{ $venue->city }}
                @endif
                @if ($venue->district)
                    · {{ $venue->district }}
                @endif
            </p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.venues') }}">@include('admin.icon', ['name' => 'back']) Клубове</a>
            <a href="{{ $venue->url }}" rel="noopener noreferrer" target="_blank">@include('admin.icon', ['name' => 'link']) Oink</a>
        </div>
    </div>

    <div class="card">
        <p class="meta">Адрес</p>
        <p>{{ $venue->address ?: '—' }}</p>
        <p class="meta">Телефон</p>
        <p>{{ $venue->phone ?: '—' }}</p>
        <p class="meta">Оценка</p>
        <p>{{ $venue->rating ?: '—' }}@if ($venue->reviews_count === 1) · 1 отзив @elseif ($venue->reviews_count) · {{ $venue->reviews_count }} отзива @endif</p>
        @if ($venue->website)
            <p class="meta">Сайт</p>
            <p><a href="{{ $venue->website }}" rel="noopener noreferrer" target="_blank">{{ $venue->website }}</a></p>
        @endif
        @if ($venue->instagram)
            <p class="meta">Instagram</p>
            <p><a href="{{ $venue->instagram }}" rel="noopener noreferrer" target="_blank">{{ $venue->instagram }}</a></p>
        @endif
        @if ($venue->facebook)
            <p class="meta">Facebook</p>
            <p><a href="{{ $venue->facebook }}" rel="noopener noreferrer" target="_blank">{{ $venue->facebook }}</a></p>
        @endif
        @if ($venue->email)
            <p class="meta">Имейл</p>
            <p><a href="mailto:{{ $venue->email }}">{{ $venue->email }}</a></p>
        @endif
        @if ($venue->latitude && $venue->longitude)
            <p class="meta">Координати</p>
            <p>{{ $venue->latitude }}, {{ $venue->longitude }}</p>
        @endif
    </div>

    @if ($venue->description)
        <div class="card">
            <h2>Описание</h2>
            <p class="story">{{ $venue->description }}</p>
        </div>
    @endif

    @if ($venue->hourLines() !== [])
        <div class="card wrap">
            <h2>Работно време</h2>
            <table>
                <tbody>
                    @foreach ($venue->hourLines() as [$day, $hours])
                        <tr>
                            <td>{{ $day }}</td>
                            <td>{{ $hours }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($venue->photos)
        <div class="card">
            <h2>Снимки</h2>
            <div class="photos">
                @foreach ($venue->photos as $photo)
                    @if (is_string($photo) && str_starts_with($photo, 'https://'))
                        <a href="{{ $photo }}" rel="noopener noreferrer" target="_blank"><img src="{{ $photo }}" alt=""></a>
                    @endif
                @endforeach
            </div>
        </div>
    @endif
@endsection
