{{-- One event in a list. A photo, the name, then the time and what it is. --}}
@php
    $item = $row['pin'];
    [$from, $to] = \App\Support\PinPage::dayRange($item);
    $kind = \App\Models\Category::label($item->category);
@endphp
<a class="event" href="{{ $row['path'] }}" data-kind="{{ $item->category }}" data-from="{{ $from }}" data-to="{{ $to }}"@if ($item->isAnonymous()) rel="nofollow" data-nosnippet @endif>
    <span class="event-photo">
        @if ($item->imageUrl())
            <img src="{{ $item->thumbUrl() }}" alt="" width="84" height="84" loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async">
        @else
            <b aria-hidden="true">{{ mb_substr($item->message, 0, 1) }}</b>
        @endif
    </span>
    <span class="event-copy">
        <strong>{{ $item->message }}</strong>
        <small>
            <span @class(['soon' => \App\Support\PinPage::startsSoon($item)])>{{ ($withDay ?? false) ? \App\Support\PinPage::dayLabel($item).', '.\App\Support\PinPage::hourLabel($item) : \App\Support\PinPage::hourLabel($item) }}</span>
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
