@extends('layouts.site')

@push('head')
    <style>
        .kit {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(132px, 1fr));
            gap: 12px;
            margin-top: 16px;
        }

        .kit-banner { grid-template-columns: 1fr; }

        .piece {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 0;
            padding: 10px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: var(--paper);
            color: inherit;
            text-decoration: none;
        }

        .piece:hover { border-color: var(--pin); }

        .frame {
            display: grid;
            place-items: center;
            min-height: 96px;
            padding: 12px;
            border-radius: 10px;
            overflow: hidden;
        }

        .frame img { display: block; max-width: 100%; height: auto; }

        .frame-mark img, .frame-logo img { width: 72px; }

        .frame-plate { background: #f3f3f6; }

        .frame-plate img { width: 72px; }

        .frame-banner { min-height: 0; padding: 0; background: var(--fill); }

        .frame-banner img { width: 100%; }

        /* The black logo needs a light place and the white one a dark place, in both looks of the site. */
        .frame-mark, .frame-logo { background: #f3f3f6; }
        .frame.is-dark { background: #0c0c0e; }

        .piece strong { font-size: 14px; }

        .piece small { color: var(--muted); font-weight: 600; }
    </style>
@endpush

@section('content')
    <h1>Медиа</h1>
    <p class="lede">Официалният знак на Kostaa е пинът с дупка в средата, само в черно и бяло. Тук са иконата, логото и банерите, готови за сваляне.</p>

    @foreach ($sections as $section)
        <section class="block">
            <h2>{{ $section['title'] }}</h2>
            <p>{{ $section['text'] }}</p>
            <div class="kit kit-{{ $section['kind'] }}">
                @foreach ($section['items'] as $item)
                    <a class="piece" href="{{ asset($item['path']) }}" download>
                        <span @class(['frame', 'frame-'.$section['kind'], 'is-dark' => str_contains($item['path'], 'white')])>
                            <img
                                src="{{ asset($item['path']) }}"
                                alt="{{ $item['label'] }}"
                                loading="lazy"
                                @if ($item['width'] && $item['height']) width="{{ $item['width'] }}" height="{{ $item['height'] }}" @endif
                            >
                        </span>
                        <strong>{{ $item['label'] }}</strong>
                        <small>{{ $item['size'] }} · Свали</small>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
@endsection
