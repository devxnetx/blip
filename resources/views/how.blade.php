@extends('layouts.site', ['full' => true])
@include('partials.pages-css')

@php
    $photos = array_values(array_filter(array_map(fn ($row) => $row['pin']->thumbUrl(), $soon)));
    $faces = fn (int $from, int $count) => array_pad(array_slice($photos, $from, $count), $count, null);
@endphp

@section('content')
    <div class="page">
        <header class="page-head">
            <h1>Как работи Kostaa</h1>
            <p>Карта на това, което се случва около теб. Гледаш я тук или в приложението. Няма регистрация.</p>
        </header>

        <section class="step">
            <div class="step-copy">
                <h2>Намери какво има в града</h2>
                <p>Избери град и ден. Събитията на едно място стоят в купчина: виждаш две имена и колко още има. Натисни я и се отваря списък.</p>
                <a class="solid" href="{{ route('map') }}">Отвори картата</a>
            </div>
            <div class="scene" aria-hidden="true">
                <div class="scene-bar"><b>София</b><i class="on">Днес</i><i>Утре</i><i>Уикенд</i></div>
                <div class="scene-stack" style="left: 36%; top: 36%">
                    <span class="fan">@foreach ($faces(0, 3) as $face)<i @if ($face) style="background-image: url('{{ $face }}')" @endif></i>@endforeach</span>
                    <b>{{ isset($soon[0]) ? $soon[0]['pin']->title() : 'Джаз вечер' }}</b><b>{{ isset($soon[1]) ? $soon[1]['pin']->title() : 'Изложба' }}</b><small>+ още 3 събития</small>
                </div>
                <div class="scene-stack" style="left: 74%; top: 58%">
                    <span class="fan">@foreach ($faces(3, 1) as $face)<i @if ($face) style="background-image: url('{{ $face }}')" @endif></i>@endforeach</span>
                    <b>{{ isset($soon[3]) ? $soon[3]['pin']->title() : 'Кино' }}</b>
                </div>
            </div>
        </section>

        <section class="step is-turned">
            <div class="step-copy">
                <h2>Разгледай по дни</h2>
                <p>Всеки град има страница с всичките си събития. Избираш ден от лентата горе и вид, например спорт или арт. Всяко събитие има час, място, описание и упътване дотам.</p>
                <a class="quiet-button" href="{{ route('pins') }}">Избери град</a>
            </div>
            <div class="scene is-list" aria-hidden="true">
                <div class="scene-days">@foreach (range(0, 5) as $day)<span @class(['on' => $day === 0])><small>{{ \Illuminate\Support\Str::ucfirst(now('Europe/Sofia')->addDays($day)->locale('bg')->translatedFormat('D')) }}</small><b>{{ now('Europe/Sofia')->addDays($day)->format('j') }}</b></span>@endforeach</div>
                @foreach (array_slice($soon, 0, 3) as $row)
                    <div class="scene-row"><i style="background-image: url('{{ $row['pin']->thumbUrl() }}')"></i><span><b>{{ $row['pin']->title() }}</b><small>{{ \App\Support\PinPage::dayLabel($row['pin']) }}, {{ $row['pin']->starts_at->copy()->timezone('Europe/Sofia')->format('H:i') }}</small></span></div>
                @endforeach
            </div>
        </section>

        <section class="step">
            <div class="step-copy">
                <h2>Остави бележка, където стоиш</h2>
                <p>В приложението натискаш „Нов пин“, пишеш до 80 знака и слагаш снимка, ако искаш. Бележката застава точно където е телефонът ти и изчезва сама след 5 минути, 1 час или 24 часа.</p>
                <p>Не иска име, имейл или профил.</p>
            </div>
            <div class="scene" aria-hidden="true">
                <div class="scene-note">Намерих сива котка до парка. Пишете, ако е ваша.<small>още 58 мин</small></div>
                <span class="scene-me"></span>
            </div>
        </section>

        <section class="answers">
            <h2>Въпроси</h2>
            <details>
                <summary>Откъде идват събитията?</summary>
                <p>От публични календари и сайтове за билети в България. Обновяваме ги автоматично. Едно и също събитие от два сайта се показва веднъж. Ако нещо е грешно, натисни „Докладвай“ на събитието или <a href="{{ route('contact') }}">ни пиши</a>.</p>
            </details>
            <details>
                <summary>Мога ли да добавя свое събитие?</summary>
                <p>Да. В приложението избери „Предстоящо“ и кога започва. Може да е до една година напред. Вижда се веднага. Ако организираш събития редовно, <a href="{{ route('contact') }}">пиши ни</a> и ще ги свържем с картата.</p>
            </details>
            <details>
                <summary>Мога ли да сложа бележка на друго място?</summary>
                <p>Не. Бележката отива там, където е телефонът. Така знаеш, че човекът наистина е бил на мястото. От едно устройство може да има една бележка на около 40 метра. За втора приложението казва „Вече имаш пин на това място.“</p>
            </details>
            <details>
                <summary>Как се отговаря на бележка?</summary>
                <p>Отвори я и напиши до 200 знака. Имаш един отговор. Може да го вижда всеки или, с „Видимо само за автора на пина“, само този, който я е пуснал.</p>
            </details>
            <details>
                <summary>Какво става, ако нещо е обидно?</summary>
                <p>Натисни „Докладвай“. Пет доклада от различни хора махат бележката заедно със снимката и отговорите. Своята махаш по всяко време с „Махни пина“.</p>
            </details>
            <details>
                <summary>Какво знаете за мен?</summary>
                <p>Мястото на бележката, която пускаш, и случаен номер на устройството. Без име и без профил. Подробностите са в <a href="{{ route('privacy') }}">Поверителност</a>.</p>
            </details>
        </section>
    </div>
@endsection
