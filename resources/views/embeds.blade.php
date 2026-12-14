@extends('layouts.site')

@push('head')
    <style>
        main { width: min(1080px, calc(100% - 48px)); }
        .doc { margin-top: 8px; }
        .doc h2 { margin: 28px 0 8px; font-size: 22px; }
        .doc p { margin: 8px 0; }
        .doc table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        .doc th, .doc td { text-align: left; padding: 8px 6px; border-bottom: 1px solid var(--line); font-size: 14px; vertical-align: top; }
        .doc code, .doc pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .doc code { font-size: 13px; }
        pre { margin: 8px 0 0; padding: 14px; border-radius: 12px; background: var(--ink); color: var(--card); overflow: auto; font-size: 13px; line-height: 1.45; }
        .try { display: inline-flex; margin-top: 8px; padding: 8px 12px; border-radius: 999px; background: var(--pin); color: #fff; font-weight: 700; text-decoration: none; }
        @media (max-width: 800px) {
            main { width: min(1080px, calc(100% - 28px)); }
        }
    </style>
@endpush

@section('content')
    <div class="doc">
        <h1>Embeds</h1>
        <p class="lede">Сложи сивата карта на Kostaa в своя сайт. Подаваш JSON с точки, ние ги рисуваме. Няма ключ и няма регистрация.</p>

        <h2>Две карти</h2>
        <p><code>/embed/pins</code> е картата на Kostaa. Пиновете се събират и се отварят както при нас, а клик показва събитието отдясно.</p>
        <p><code>/embed/clusters</code> хваща офертите, които са на метри една от друга, и ги държи в един клъстер. Клик отваря списъка отдясно, с бутон към покупката.</p>
        <pre>&lt;iframe src="{{ url('/embed/pins') }}?data=https://example.com/places.json" title="Карта на Kostaa" style="width:100%;height:640px;border:0"&gt;&lt;/iframe&gt;</pre>
        <pre>&lt;iframe src="{{ url('/embed/clusters') }}?data=https://example.com/places.json" title="Клъстери на Kostaa" style="width:100%;height:640px;border:0"&gt;&lt;/iframe&gt;</pre>
        <p>И двете тръгват от Стара Загора и дозареждат следващия изглед, докато местиш картата. Адресът е <code>https</code>, без пренасочване, до 8 MB и до 5000 точки.</p>

        <h2>JSON</h2>
        <p>Версия 1. Задължителни са <code>id</code>, <code>title</code>, <code>latitude</code> и <code>longitude</code>.</p>
        <table>
            <thead>
                <tr><th>Поле</th><th>Описание</th></tr>
            </thead>
            <tbody>
                <tr><td><code>id</code></td><td>Твой стабилен идентификатор.</td></tr>
                <tr><td><code>title</code></td><td>Името върху картата.</td></tr>
                <tr><td><code>latitude</code>, <code>longitude</code></td><td>Координати.</td></tr>
                <tr><td><code>image</code></td><td>Снимка на <code>https</code>. Може да липсва.</td></tr>
                <tr><td><code>summary</code></td><td>Кратък текст. Може да липсва.</td></tr>
                <tr><td><code>price</code></td><td>Текст, както искаш да се вижда. Може да липсва.</td></tr>
                <tr><td><code>call_to_action</code></td><td><code>label</code> и <code>url</code>. Бутонът отваря адреса на твоя сайт.</td></tr>
            </tbody>
        </table>
        <pre>{{ json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>

        <h2>Партньори</h2>
        <p>Ако данните ти вече са в друг вид, пиши ни от <a href="{{ route('contact') }}">контакта</a>. Партньорските адреси са <code>/embed/pins/име</code> и <code>/embed/clusters/име</code>. Ние държим превода към този JSON и кеша.</p>
        <p>Makaroon е първият. Техният файл си остава техен. <code>seo_url</code> става бутон „Купи“. Офертите на едно място се отварят като списък.</p>
        <a class="try" href="{{ route('embed.clusters.partner', 'makaroon') }}">Виж Makaroon</a>
    </div>
@endsection
