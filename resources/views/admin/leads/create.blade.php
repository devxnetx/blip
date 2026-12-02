@extends('admin.layout')

@section('title', 'Нов лийд')

@section('content')
    <div class="page-head">
        <div>
            <h1>Нов лийд</h1>
            <p class="lede">Име и имейл стигат. Снимка, телефон, сайт и социални мрежи са по избор.</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.leads') }}">@include('admin.icon', ['name' => 'back']) Назад</a>
        </div>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('admin.leads.store') }}" enctype="multipart/form-data">
            @include('admin.leads.form', ['lead' => new \App\Models\Lead])
        </form>
    </div>
@endsection
