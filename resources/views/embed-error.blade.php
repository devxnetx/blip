<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Картата не може да се покаже — Kostaa</title>
    @include('partials.theme')
    <style>
        body { display: grid; min-height: 100vh; margin: 0; place-content: center; padding: 24px; background: var(--paper); color: var(--ink); font: 17px/1.5 "Sofia Sans", sans-serif; text-align: center; }
        p { margin: 6px 0 0; color: var(--muted); }
        a { color: var(--pin); }
    </style>
</head>
<body>
    <strong>Картата не може да се покаже</strong>
    <p>{{ $message }}</p>
    <p><a href="{{ route('embeds') }}" target="_blank" rel="noopener">Какъв адрес е нужен</a></p>
</body>
</html>
