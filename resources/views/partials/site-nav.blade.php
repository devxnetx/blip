<svg class="nav-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="nav-map" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></symbol>
    <symbol id="nav-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></symbol>
    <symbol id="nav-media" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></symbol>
    <symbol id="nav-api" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="8 8 4 12 8 16"/><polyline points="16 8 20 12 16 16"/><line x1="14" y1="6" x2="10" y2="18"/></symbol>
    <symbol id="nav-embed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/></symbol>
    <symbol id="nav-changelog" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></symbol>
    <symbol id="nav-how" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></symbol>
    <symbol id="nav-mail" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22 6 12 13 2 6"/></symbol>
    <symbol id="nav-discord" viewBox="0 0 24 24" fill="currentColor"><path d="M19.27 5.33A17.4 17.4 0 0 0 15 4a.1.1 0 0 0-.1.05c-.18.33-.39.76-.53 1.09a16.1 16.1 0 0 0-4.74 0c-.14-.34-.36-.76-.54-1.09A.1.1 0 0 0 9 4a17.4 17.4 0 0 0-4.27 1.33.09.09 0 0 0-.04.03C2.2 9.05 1.5 12.67 1.84 16.24c0 .03.02.06.05.07 1.8 1.32 3.53 2.12 5.24 2.65a.1.1 0 0 0 .11-.04c.4-.55.76-1.13 1.07-1.74a.1.1 0 0 0-.05-.14 11.2 11.2 0 0 1-1.53-.73.1.1 0 0 1-.01-.17c.1-.08.2-.16.3-.24a.1.1 0 0 1 .1-.01c3.2 1.46 6.66 1.46 9.82 0a.1.1 0 0 1 .1.01c.1.08.2.16.3.24a.1.1 0 0 1-.01.17c-.49.28-1 .52-1.53.73a.1.1 0 0 0-.05.14c.32.61.68 1.19 1.07 1.74a.1.1 0 0 0 .11.04c1.72-.53 3.45-1.33 5.24-2.65a.1.1 0 0 0 .05-.07c.41-4.2-.69-7.79-2.9-10.88a.08.08 0 0 0-.04-.03zM8.52 14.1c-.96 0-1.75-.88-1.75-1.96s.77-1.96 1.75-1.96 1.76.88 1.75 1.96c0 1.08-.77 1.96-1.75 1.96zm6.96 0c-.96 0-1.75-.88-1.75-1.96s.78-1.96 1.75-1.96 1.75.88 1.75 1.96c.01 1.08-.78 1.96-1.75 1.96z"/></symbol>
</svg>
<nav class="site-nav" id="site-nav" aria-label="Сайт">
    <a class="brand" href="{{ url('/') }}">@include('partials.logo', ['height' => 30])<span>Kostaa</span></a>
    <div class="nav-main">
        <a href="{{ route('map') }}">Карта</a>
        <a href="{{ route('pins') }}" @class(['is-on' => request()->routeIs('pins', 'pins.city', 'pins.show')])>Събития</a>
        <a href="{{ route('how') }}" @class(['is-on' => request()->routeIs('how')])>Как работи</a>
        <a href="{{ \App\Support\SiteLinks::DISCORD }}" target="_blank" rel="noopener noreferrer">Discord</a>
    </div>
    <button type="button" class="nav-burger" id="nav-burger" aria-expanded="false" aria-controls="site-menu" aria-label="Меню"><span></span></button>
    <div class="nav-menu" id="site-menu">
        <div class="nav-first">
            <a href="{{ route('map') }}" @class(['is-on' => request()->routeIs('map')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-map"></use></svg>Карта</a>
            <a href="{{ route('pins') }}" @class(['is-on' => request()->routeIs('pins', 'pins.city', 'pins.show')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-pin"></use></svg>Събития</a>
        </div>
        <div class="nav-list">
            <a href="{{ route('how') }}" @class(['is-on' => request()->routeIs('how')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-how"></use></svg>Как работи</a>
            <a class="discord-link" href="{{ \App\Support\SiteLinks::DISCORD }}" target="_blank" rel="noopener noreferrer"><svg class="nav-icon" aria-hidden="true"><use href="#nav-discord"></use></svg>Discord</a>
            <a href="{{ route('contact') }}" @class(['is-on' => request()->routeIs('contact')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-mail"></use></svg>Контакт</a>
            <a href="{{ route('changelog') }}" @class(['is-on' => request()->routeIs('changelog')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-changelog"></use></svg>Новото в Kostaa</a>
            <a href="{{ route('media') }}" @class(['is-on' => request()->routeIs('media')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-media"></use></svg>Медиа</a>
            <a href="{{ route('embeds') }}" @class(['is-on' => request()->routeIs('embeds')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-embed"></use></svg>Карта за твоя сайт</a>
            <a href="{{ route('api.docs') }}" @class(['is-on' => request()->routeIs('api.docs')])><svg class="nav-icon" aria-hidden="true"><use href="#nav-api"></use></svg>API</a>
        </div>
        <div class="nav-theme"><span id="theme-label">Тъмен режим</span><button type="button" class="theme-switch" id="theme-switch" aria-pressed="true" aria-labelledby="theme-label"><i aria-hidden="true"></i></button></div>
    </div>
</nav>
