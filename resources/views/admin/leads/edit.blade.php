@extends('admin.layout')

@section('title', 'Редакция на '.$lead->name)

@section('content')
    <div class="page-head">
        <div>
            <h1>Редакция</h1>
            <p class="lede">{{ $lead->email }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.leads') }}">@include('admin.icon', ['name' => 'back']) Назад</a>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.leads.update', $lead) }}" enctype="multipart/form-data">
            @include('admin.leads.form', ['lead' => $lead])
        </form>
    </div>
@endsection
