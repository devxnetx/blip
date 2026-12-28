@extends('layouts.site', ['full' => true])
@include('partials.pages-css')

@section('content')
    <div class="page docs">
        <nav class="docs-nav" aria-label="Съдържание">
            <a href="#start">Начало</a>
            <a href="#events">Събития</a>
            <a href="#event">Едно събитие</a>
            <a href="#lists">Градове, видове, време</a>
            <a href="#errors">Грешки и лимити</a>
        </nav>
        <div class="docs-body">
            <header class="page-head" id="start">
                <h1>API</h1>
                <p>Събитията от картата в JSON: по град, вид, ден, дума и място. За сайтове, приложения и медии.</p>
            </header>

            <section>
                <h2>Първа заявка</h2>
                <p>Нужен ти е ключ. <a href="{{ route('contact') }}">Пиши ни</a> за какво ще го ползваш и ще ти го пратим с цената. После го слагаш в заглавието на всяка заявка.</p>
                <pre data-copy>curl -H "Authorization: Bearer kst_твоят_ключ" \
  "{{ $base }}/events?city={{ $exampleCity }}&amp;time=weekend"</pre>
                <p>Адресът е <code>{{ $base }}</code>. Отговорите са JSON в UTF-8. Часовете са в UTC по ISO 8601. Пази ключа на сървъра си, а не в кода на страницата.</p>
            </section>

            <section id="events">
                <h2><span class="verb">GET</span> /events</h2>
                <p>Събитията, които още не са свършили, подредени по начален час. Всички параметри са по избор и се комбинират.</p>
                <dl class="params">
                    <div><dt><code>city</code></dt><dd>Град от <a href="#lists">/cities</a>, например <code>{{ $exampleCity }}</code>. Събитието се брои към най-близкия град до 18 км.</dd></div>
                    <div><dt><code>type</code></dt><dd>Вид от <a href="#lists">/types</a>, например <code>event</code>.</dd></div>
                    <div><dt><code>time</code></dt><dd>@foreach ($times as $time)<code>{{ $time['id'] }}</code>@if (! $loop->last), @endif @endforeach. Без него е <code>all</code>. Например <code>time=now</code> връща вече започналите.</dd></div>
                    <div><dt><code>from</code>, <code>to</code></dt><dd>Дни във вида <code>2027-01-15</code>, по Европа/София. Връща всичко, което тече в тях.</dd></div>
                    <div><dt><code>q</code></dt><dd>Думи от името или описанието. Трябва да ги има всичките.</dd></div>
                    <div><dt><code>latitude</code>, <code>longitude</code>, <code>radius</code></dt><dd>Около точка. Радиусът е в километри, до 100, и без него е 10.</dd></div>
                    <div><dt><code>page</code>, <code>limit</code></dt><dd>Страница от 1 и брой до 100. Без него е 50. <code>next</code> е следващата страница или <code>null</code>.</dd></div>
                </dl>
                <h3>Отговор</h3>
                <pre data-copy>{{ $eventsJson }}</pre>
                <p><code>url</code> е страницата на събитието в Kostaa. Сложи връзка към нея, когато показваш събитието. <code>thumb_url</code> е малка квадратна снимка за списъци.</p>
            </section>

            <section id="event">
                <h2><span class="verb">GET</span> /events/{id}</h2>
                <p>Едно събитие по неговия <code>id</code>, в <code>data</code>. Когато свърши, отговорът е 404.</p>
                <pre data-copy>curl -H "Authorization: Bearer kst_твоят_ключ" "{{ $base }}/events/481"</pre>
            </section>

            <section id="lists">
                <h2>Градове, видове, време</h2>
                <p>Стойностите за филтрите. Сменят се рядко, затова ги пази при себе си.</p>
                <h3><span class="verb">GET</span> /cities</h3>
                <p class="slugs">@foreach ($cities as $city)<span>{{ $city['name'] }} <code>{{ $city['slug'] }}</code></span>@endforeach</p>
                <h3><span class="verb">GET</span> /types</h3>
                <p class="slugs">@foreach ($types as $type)<span>{{ $type['name'] }} <code>{{ $type['slug'] }}</code></span>@endforeach</p>
                <h3><span class="verb">GET</span> /times</h3>
                <dl class="params">
                    @foreach ($times as $time)
                        <div><dt><code>{{ $time['id'] }}</code></dt><dd>{{ $time['detail'] }}</dd></div>
                    @endforeach
                </dl>
                <details class="more-json">
                    <summary>Вид на отговорите</summary>
                    <pre data-copy>{{ $citiesJson }}</pre>
                    <pre data-copy>{{ $typesJson }}</pre>
                    <pre data-copy>{{ $timesJson }}</pre>
                </details>
            </section>

            <section id="errors">
                <h2>Грешки и лимити</h2>
                <dl class="params">
                    <div><dt><code>401</code></dt><dd>Ключът липсва, сгрешен е или е спрян.</dd></div>
                    <div><dt><code>404</code></dt><dd>Събитието е свършило или го няма.</dd></div>
                    <div><dt><code>422</code></dt><dd>Параметър с невалидна стойност. <code>errors</code> казва кой.</dd></div>
                    <div><dt><code>429</code></dt><dd>Над 120 заявки в минута. Изчакай толкова секунди, колкото пише в <code>Retry-After</code>.</dd></div>
                </dl>
                <p>Събитията се обновяват веднъж на ден. Пазене на отговора за 10 минути е напълно достатъчно.</p>
                <p>Искаш готова карта вместо данни? Виж <a href="{{ route('embeds') }}">Карта за твоя сайт</a>.</p>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('pages.js') }}?v={{ filemtime(public_path('pages.js')) }}" defer></script>
@endpush
