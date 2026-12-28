<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('partials.social')
    @include('partials.icons')
    @include('partials.umami')
    @include('partials.theme')
    <link rel="stylesheet" href="{{ asset('site.css') }}?v={{ filemtime(public_path('site.css')) }}">
    @stack('head')
    @isset($phoneBar)
        <link rel="stylesheet" href="{{ asset('phone-bar.css') }}?v={{ filemtime(public_path('phone-bar.css')) }}">
    @endisset
</head>
<body @class(['is-wide' => $wide ?? false, 'has-phone-bar' => isset($phoneBar)])>
    @include('partials.site-nav')
    @auth
        @include('partials.admin-dock')
    @endauth
    <main @class(['is-wide' => $wide ?? false, 'is-full' => $full ?? false])>
        @yield('content')
    </main>
    @isset($phoneBar)
        @include('partials.phone-bar', $phoneBar)
    @endisset
    @stack('scripts')
    <script>
        (function () {
            var button = document.getElementById('theme-switch');
            if (!button) return;
            function paint(dark) {
                if (dark) document.documentElement.removeAttribute('data-theme');
                else document.documentElement.setAttribute('data-theme', 'light');
                button.setAttribute('aria-pressed', dark ? 'true' : 'false');
            }
            paint(document.documentElement.getAttribute('data-theme') !== 'light');
            var dock = document.getElementById('admin-dock');
            var cog = document.getElementById('admin-cog');
            if (dock && cog) {
                var menu = document.getElementById('admin-menu');
                var scrim = document.getElementById('admin-scrim');
                function setAdminMenu(open) {
                    dock.classList.toggle('is-open', open);
                    cog.setAttribute('aria-expanded', open ? 'true' : 'false');
                    menu.setAttribute('aria-hidden', open ? 'false' : 'true');
                    menu.inert = !open;
                    scrim.hidden = !open;
                }
                cog.addEventListener('click', function () {
                    setAdminMenu(!dock.classList.contains('is-open'));
                });
                scrim.addEventListener('click', function () { setAdminMenu(false); });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') setAdminMenu(false);
                });
            }
            button.addEventListener('click', function () {
                var dark = document.documentElement.getAttribute('data-theme') === 'light';
                paint(dark);
                try { localStorage.setItem('kostaa-theme', dark ? 'dark' : 'light'); } catch (e) {}
            });
            var nav = document.getElementById('site-nav');
            var burger = document.getElementById('nav-burger');
            var menu = document.getElementById('site-menu');
            if (nav && burger && menu) {
                function setNav(open) {
                    nav.classList.toggle('is-open', open);
                    document.body.classList.toggle('nav-open', open);
                    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
                    burger.setAttribute('aria-label', open ? 'Затвори' : 'Меню');
                }
                burger.addEventListener('click', function () {
                    setNav(!nav.classList.contains('is-open'));
                });
                document.addEventListener('click', function (event) {
                    if (!nav.classList.contains('is-open') || nav.contains(event.target)) return;
                    setNav(false);
                });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') setNav(false);
                });
                menu.addEventListener('click', function (event) {
                    if (event.target.closest('a')) setNav(false);
                });
            }
        })();
    </script>
</body>
</html>
