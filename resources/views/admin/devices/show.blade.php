@extends('admin.layout')

@section('title', 'Устройство #'.$device->id)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $device->label ?: 'Устройство' }} #{{ $device->id }}</h1>
            <p class="lede">Номерът е даден на този телефон. Отпечатъкът е скритият му идентификатор. Пиновете остават тук и след като изтекат.</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.devices.edit', $device) }}">@include('admin.icon', ['name' => 'edit']) Редакция</a>
            @if ($device->isBanned())
                <form method="POST" action="{{ route('admin.devices.unban', $device) }}">
                    @csrf
                    <button class="good" type="submit">@include('admin.icon', ['name' => 'back']) Върни</button>
                </form>
            @elseif (! $device->isImporter())
                <form method="POST" action="{{ route('admin.devices.ban', $device) }}" onsubmit="return confirm('Забраняваш ли това устройство? Активните пинове изчезват от картата.')">
                    @csrf
                    <button class="danger" type="submit">@include('admin.icon', ['name' => 'ban']) Забрани</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="facts">
            <div><b>{{ $device->pins_count }}</b><span>пина общо</span></div>
            <div><b>{{ $device->active_pins_count }}</b><span>активни</span></div>
            <div><b>{{ $device->first_seen_at?->format('d.m.Y') ?: '—' }}</b><span>първи път</span></div>
            <div><b>{{ $device->last_seen_at?->format('d.m.Y H:i') ?: '—' }}</b><span>последно</span></div>
        </div>
        <p class="meta">Отпечатък <code>{{ $device->device_hash }}</code></p>
        @if ($device->isBanned())
            <p class="meta">Забранено на {{ $device->banned_at->format('d.m.Y H:i') }}. Скритите пинове остават изтекли, дори ако върнеш достъпа.</p>
        @endif
        @if ($device->isImporter())
            <form method="POST" action="{{ route('admin.devices.pins', $device) }}">
                @csrf
                <label class="switch compact">
                    <input type="checkbox" name="pins_enabled" value="1" @checked($device->showsPins()) onchange="this.form.submit()" aria-label="Пинове на картата">
                    <i aria-hidden="true"></i>
                    <span>{{ $device->showsPins() ? 'На картата' : 'Скрити от картата' }}</span>
                </label>
            </form>
            <p class="meta">Изключването маха пиновете от картата. Те остават в този списък и се връщат, като включиш доставчика.</p>
        @endif
    </div>

    <div class="card wrap">
        <h2>Пинове</h2>
        @if ($pins->isEmpty())
            <p>Няма пинове.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Съобщение</th>
                        <th>Град</th>
                        <th>Категория</th>
                        <th>Място</th>
                        <th>Създаден</th>
                        <th>Статус</th>
                        <th class="actions">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pins as $pin)
                        <tr>
                            <td>{{ $pin->message }}</td>
                            <td>{{ $pin->cityName() ?: '—' }}</td>
                            <td>{{ \App\Models\Category::label($pin->category) }}</td>
                            <td>{{ number_format($pin->latitude, 5, '.', '') }}, {{ number_format($pin->longitude, 5, '.', '') }}</td>
                            <td class="date">{{ $pin->created_at?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</td>
                            <td>
                                @if ($device->isImporter() && ! $device->showsPins() && $pin->expires_at->isFuture())
                                    <span class="pill off">Спрян</span>
                                @elseif ($pin->expires_at->isFuture())
                                    <span class="pill">Активен</span>
                                @else
                                    <span class="pill off">Скрит</span>
                                @endif
                            </td>
                            <td class="actions">
                                <span class="cell-actions">
                                    @if ($pin->expires_at->isFuture())
                                        <a href="{{ route('map', ['pin' => $pin->id]) }}">@include('admin.icon', ['name' => 'map']) Преглед</a>
                                        <form method="POST" action="{{ route('admin.pins.hide', $pin) }}" onsubmit="return confirm('Скриваш ли пина от картата? Той остава в историята.')">
                                            @csrf
                                            <button class="danger" type="submit">@include('admin.icon', ['name' => 'hide']) Скрий</button>
                                        </form>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @include('admin.pager', ['page' => $pins])
@endsection
