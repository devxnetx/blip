@extends('admin.layout')

@section('title', 'Доклади')

@section('content')
    <div class="page-head">
        <div>
            <h1>Доклади</h1>
            <p class="lede">Сривове от приложението и доклади за пинове. И двете отиват в един и същ канал в Discord.</p>
        </div>
    </div>

    <h2>Сривове</h2>
    @if ($crashes->isEmpty())
        <p class="lede">Още няма сривове.</p>
    @else
        <div class="card wrap">
            <table>
                <thead>
                    <tr>
                        <th>Кога</th>
                        <th>Платформа</th>
                        <th>Съобщение</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($crashes as $crash)
                        <tr>
                            <td class="date">{{ $crash->created_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                            <td>{{ $crash->platform ?: '—' }}@if ($crash->fatal) · fatal @endif</td>
                            <td>
                                {{ $crash->message }}
                                @if ($crash->stack)
                                    <details>
                                        <summary>Стек</summary>
                                        <pre>{{ $crash->stack }}</pre>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>Пинове</h2>
    @if ($reports->isEmpty())
        <p class="lede">Още няма доклади за пинове.</p>
    @else
        <div class="card wrap">
            <table>
                <thead>
                    <tr>
                        <th>Кога</th>
                        <th>Причина</th>
                        <th>Пин</th>
                        <th>Текст</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td class="date">{{ $report->created_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                            <td>{{ $report->label() }}</td>
                            <td><a href="{{ route('map', ['pin' => $report->pin_id]) }}">#{{ $report->pin_id }}</a></td>
                            <td>{{ \Illuminate\Support\Str::limit($report->pin?->message, 80) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
