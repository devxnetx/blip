@extends('admin.layout')

@section('title', 'Лийдове')

@section('content')
    <div class="page-head">
        <div>
            <h1>Лийдове</h1>
            <p class="lede">Име и имейл са задължителни. Останалото може да остане празно.</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.leads.send') }}" class="solid">@include('admin.icon', ['name' => 'mail']) Изпрати</a>
            <a href="{{ route('admin.leads.create') }}">@include('admin.icon', ['name' => 'plus']) Добави лийд</a>
        </div>
    </div>

    @if ($leads->isEmpty())
        <p class="lede">Още няма лийдове.</p>
    @else
        <div class="card wrap">
            <table>
                <thead>
                    <tr>
                        <th>Име</th>
                        <th>Имейл</th>
                        <th>Телефон</th>
                        <th>Уебсайт</th>
                        <th class="actions">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($leads as $lead)
                        <tr>
                            <td>{{ $lead->name }}</td>
                            <td>{{ $lead->email }}</td>
                            <td>{{ $lead->phone ?: '—' }}</td>
                            <td>{{ $lead->website ?: '—' }}</td>
                            <td class="actions">
                                <span class="cell-actions">
                                    <a href="{{ route('admin.leads.edit', $lead) }}">@include('admin.icon', ['name' => 'edit']) Редакция</a>
                                    <form method="POST" action="{{ route('admin.leads.destroy', $lead) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="danger">@include('admin.icon', ['name' => 'trash']) Изтрий</button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('admin.pager', ['page' => $leads])
    @endif
@endsection
