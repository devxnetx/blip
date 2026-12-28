{{-- Every page includes this first. It puts the saved look on <html> before anything is drawn. Dark is the default. --}}
<script>
(function (root) {
    try { if (/[?&]theme=light\b/.test(location.search) || localStorage.getItem('kostaa-theme') === 'light') root.setAttribute('data-theme', 'light'); } catch (e) {}
})(document.documentElement);
</script>
<meta name="theme-color" content="#0c0c0e">
<link rel="preload" href="{{ asset('fonts/sofia-sans-cyrillic.woff2') }}?v=1" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('theme.css') }}?v={{ filemtime(public_path('theme.css')) }}">
