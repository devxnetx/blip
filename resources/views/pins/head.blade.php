@push('head')
    <link rel="stylesheet" href="{{ asset('pins.css') }}?v={{ filemtime(public_path('pins.css')) }}">
    @if ($jsonLd)
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}</script>
    @endif
@endpush

@push('scripts')
    <script src="{{ asset('pins.js') }}?v={{ filemtime(public_path('pins.js')) }}" defer></script>
@endpush
