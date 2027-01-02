@extends('layouts.site', ['full' => true])
@include('partials.pages-css')

@section('content')
    <div class="page embeds">
        <header class="page-head">
            <h1>Карта за твоя сайт</h1>
            <p>Имаш списък със събития или места? Дай ни адреса му и получаваш картата на Kostaa с твоите неща в нея: купчини, списък, търсене, градове и дни.</p>
            <p class="button-row"><a class="solid" href="#code">Вземи кода</a><a class="quiet-button" href="{{ route('embed.partner', 'makaroon') }}" target="_blank" rel="noopener">Виж Makaroon</a></p>
        </header>

        <iframe class="embed-live" src="{{ route('embed.partner', 'makaroon') }}" title="Примерна карта с офертите на Makaroon" loading="lazy" allow="geolocation"></iframe>
        <p class="embed-credit">Истинската карта с офертите на Makaroon. Работи и тук.</p>

        <section id="code">
            <h2>Сложи я за две минути</h2>
            <p>Адресът трябва да е публичен и с <code>https</code>. Няма ключ и няма регистрация.</p>
            <label class="embed-ask" for="embed-url">Адрес на твоя JSON
                <input id="embed-url" type="url" placeholder="https://example.com/places.json" autocomplete="off" spellcheck="false" data-base="{{ route('embed') }}">
            </label>
            <pre data-copy id="embed-code">&lt;iframe src="{{ route('embed') }}?data=https://example.com/places.json" title="Карта" style="width:100%;height:640px;border:0" allow="geolocation"&gt;&lt;/iframe&gt;</pre>
            <p><a class="quiet-button" id="embed-try" href="{{ route('embed') }}" target="_blank" rel="noopener" hidden>Пробвай картата</a></p>
            <p>Картата е тъмна. За светла добави <code>&amp;theme=light</code>. За да се отвори на определен град, добави например <code>&amp;city=sofiia</code>. Иначе започва от града, в който имаш най-много.</p>
        </section>

        <section>
            <h2>Какъв да е файлът</h2>
            <p>Списък <code>items</code>. Нужни са <code>id</code>, <code>title</code>, <code>latitude</code> и <code>longitude</code>. Останалото е по избор и колкото повече дадеш, толкова повече прави картата.</p>
            <div class="docs-pair">
                <dl class="params">
                    <div><dt><code>image</code></dt><dd>Снимка с <code>https</code>. Стои на картата и в списъка.</dd></div>
                    <div><dt><code>summary</code></dt><dd>Описание, до 400 знака.</dd></div>
                    <div><dt><code>price</code></dt><dd>Цената така, както искаш да се вижда.</dd></div>
                    <div><dt><code>starts_at</code>, <code>ends_at</code></dt><dd>Начало и край по ISO 8601. Без часова зона е българско време. С тях се появяват филтрите за дни, а миналите събития се махат сами.</dd></div>
                    <div><dt><code>category</code></dt><dd>Вид, например „Концерт“. От видовете стават бутони над списъка.</dd></div>
                    <div><dt><code>call_to_action</code></dt><dd><code>label</code> и <code>url</code>. Бутонът води към твоята страница.</dd></div>
                </dl>
                <pre data-copy>{{ json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
            <p>До 5000 места и 8 MB. Адресът не трябва да пренасочва. Четем файла най-много веднъж на 10 минути.</p>
        </section>

        <section>
            <h2>Файлът ти изглежда другояче?</h2>
            <p>Не го сменяй. <a href="{{ route('contact') }}">Прати ни адреса</a> и ние ще напишем превода, както направихме за Makaroon. Получаваш собствен адрес на картата.</p>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('pages.js') }}?v={{ filemtime(public_path('pages.js')) }}" defer></script>
@endpush
