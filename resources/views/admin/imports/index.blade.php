@extends('admin.layout')

@section('title', 'Импорти')

@section('content')
    <div class="page-head">
        <div>
            <h1>Импорти</h1>
            <p class="lede">Всяко нощно четене оставя ред: колко пина влязоха, колко са без място и дали свърши.</p>
        </div>
    </div>

    <div class="health">
        @foreach ($health as $row)
            <div @class(['card', 'is-failing' => $row['failing']])>
                <strong>{{ $row['label'] }}</strong>
                <span @class(['pill', 'off' => $row['failing']])>{{ $row['failing'] ? 'Не работи' : 'Работи' }}</span>
                <p class="meta">
                    @if ($row['good'])
                        Последно успешно: {{ $row['good']->started_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}, {{ $row['good']->pins_count }} пина
                    @else
                        Още не е успявал
                    @endif
                </p>
                @if ($row['failing'])
                    <p class="meta">{{ $row['last']->error }}</p>
                @endif
            </div>
        @endforeach
    </div>

    <div class="card wrap">
        @if ($imports->isEmpty())
            <p>Няма импорти.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Кога</th>
                        <th>Източник</th>
                        <th>Пинове</th>
                        <th>Без място</th>
                        <th>Време</th>
                        <th>Резултат</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($imports as $import)
                        <tr>
                            <td class="date">{{ $import->started_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                            <td>{{ $import->sourceLabel() }}</td>
                            <td>{{ $import->pins_count }}</td>
                            <td>{{ $import->unassigned_count }}</td>
                            <td>{{ $import->durationLabel() }}</td>
                            <td>
                                @if ($import->finished_at === null)
                                    <span class="pill">Върви</span>
                                @elseif ($import->successful)
                                    <span class="pill">Успешен</span>
                                @else
                                    <span class="pill off">Неуспешен</span>
                                    @if ($import->error)
                                        <div class="meta">{{ $import->error }}</div>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <style>
        .health { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px; margin-bottom: 16px; }
        .health .card { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 2px 12px; margin: 0; }
        .health .meta { grid-column: 1 / -1; margin: 4px 0 0; }
        .health .is-failing { box-shadow: inset 0 0 0 1.5px var(--danger); }
    </style>
@endsection
