{{-- The bar at the bottom of a phone. On the map its buttons open drawers. On other pages they are links. --}}
@php
    $onMap = $onMap ?? false;
    $active = $active ?? '';
    $citySlug = $citySlug ?? null;
    $mapQuery = $citySlug ? ['city' => $citySlug] : [];
    $tabs = [
        'map' => ['Карта', 'open-map-tab', route('map', $mapQuery), '<path d="M9 4 3.5 6.3v13.7L9 17.7l6 2.3 5.5-2.3V4L15 6.3z"/><path d="M9 4v13.7M15 6.3V20"/>'],
        'list' => [$listName ?? 'Събития', 'open-list', $citySlug ? route('pins.city', $citySlug) : route('map', ['view' => 'list']), '<rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/>'],
        'cities' => ['Градове', 'open-cities-tab', route('pins'), '<path d="M4 20V9l5-3v14M9 20V4h7v16M16 20v-9h4v9M3 20h18M12 8h1M12 12h1M12 16h1"/>'],
        'search' => ['Търси', 'open-search-mobile', route('map', [...$mapQuery, 'view' => 'search']), '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>'],
    ];
@endphp
<nav class="phone-bar" aria-label="Основни">
    @foreach ($tabs as $key => [$label, $id, $href, $icon])
        @if ($onMap)
            <button id="{{ $id }}" type="button" @class(['is-on' => $active === $key])><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg><span>{{ $label }}</span></button>
        @else
            <a href="{{ $href }}" @class(['is-on' => $active === $key]) @if ($active === $key) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg><span>{{ $label }}</span></a>
        @endif
    @endforeach
</nav>
