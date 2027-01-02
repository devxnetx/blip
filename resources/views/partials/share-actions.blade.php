{{-- A phone gets its own share sheet, which also copies. A computer gets „Копирай“. The script leaves one of the two.
     The mark after a click takes the place of the icon, so nothing around the button moves. --}}
@php $done = '<svg class="done" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>'; @endphp
<button class="act is-icon" id="{{ $share }}" type="button" title="Сподели" aria-label="Сподели" @isset($url) data-url="{{ $url }}" data-title="{{ $title }}" @endisset hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V4M8 7.5 12 3.5l4 4M6 11H5v9h14v-9h-1"/></svg>{!! $done !!}</button>
<button class="act is-icon" id="{{ $copy }}" type="button" title="Копирай адреса" aria-label="Копирай адреса" @isset($url) data-url="{{ $url }}" @endisset><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3A4 4 0 0 0 13 5.300l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/></svg>{!! $done !!}</button>
@isset($report)
    <button class="act is-icon" id="{{ $report }}" type="button" title="Докладвай" aria-label="Докладвай" @isset($pinId) data-pin="{{ $pinId }}" @endisset><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 21V4M6 4.500c4-2 7 2 12 0v9c-5 2-8-2-12 0"/></svg>{!! $done !!}</button>
@endisset
