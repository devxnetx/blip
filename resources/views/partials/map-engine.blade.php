<script src="{{ asset('vendor/maplibre-gl/5.15.0/maplibre-gl.js') }}?v=5.15.0"></script>
<script src="{{ asset('map-engine.js') }}?v={{ filemtime(public_path('map-engine.js')) }}"
    data-style="{{ asset('vendor/leaflet/1.9.4/leaflet.css') }}?v=1.9.4"
    data-leaflet="{{ asset('vendor/leaflet/1.9.4/leaflet.js') }}?v=1.9.4"
    data-renderer="{{ asset('vendor/protomaps-leaflet/5.1.0/protomaps-leaflet.js') }}?v=5.1.0"
    data-flat="{{ asset('flat-map.js') }}?v={{ filemtime(public_path('flat-map.js')) }}"></script>
