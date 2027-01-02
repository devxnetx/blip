{{-- One event in a list. A photo, the name, then the time and what it is. --}}
@php
    $item = $row['pin'];
    [$from, $to] = \App\Support\PinPage::dayRange($item);
    $kind = $item->category === 'event' ? '' : \App\Models\Category::label($item->category);
    $dates = $row['dates'] ?? [$row];
    $others = count($dates) - 1;
    $name = $others > 0 ? $item->series_name : $item->title();
    // A chosen day shows the hour and the page of its own date.
    $byDay = $others === 0 ? null : array_map(fn ($date) => [
        ...\App\Support\PinPage::dayRange($date['pin']), $date['path'], \App\Support\PinPage::hourLabel($date['pin']),
    ], $dates);
@endphp
<a class="event" href="{{ $row['path'] }}" data-kind="{{ $item->category }}" data-from="{{ $from }}" data-to="{{ $to }}"@if ($item->isAnonymous()) rel="nofollow" data-nosnippet @endif @if ($byDay) data-dates="{{ json_encode($byDay, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" @endif>
    <span class="event-photo">
        @if ($item->imageUrl())
            <img src="{{ $item->thumbUrl() }}" alt="" width="84" height="84" loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async">
        @else
            <b aria-hidden="true">{{ mb_substr($name, 0, 1) }}</b>
        @endif
    </span>
    <span class="event-copy">
        <strong>{{ $name }}</strong>
        <small>
            <span data-hour @class(['soon' => \App\Support\PinPage::startsSoon($item)])>{{ ($withDay ?? false) ? \App\Support\PinPage::dayLabel($item).', '.\App\Support\PinPage::hourLabel($item) : \App\Support\PinPage::hourLabel($item) }}</span>
            @if ($others > 0)
                <span class="more-dates">още {{ $others }} {{ $others === 1 ? 'дата' : 'дати' }}</span>
            @endif
            @if (isset($row['city']))
                <span>{{ $row['city'] }}</span>
            @elseif ($kind !== '' && $kind !== '—')
                <span>{{ $kind }}</span>
            @endif
            @if (($row['meters'] ?? 0) >= 2500 && ! isset($row['city']))
                <span>{{ \App\Support\PinPage::distanceLabel($row['meters']) }} от центъра</span>
            @endif
        </small>
    </span>
</a>
