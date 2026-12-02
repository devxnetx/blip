@extends('admin.layout')

@section('title', 'Изпрати писмо')

@section('content')
    <div class="page-head">
        <div>
            <h1>Изпрати писмо</h1>
            <p class="lede">Текстът влиза в шаблона на Kostaa. Хората в CC виждат адресите си. Хората в BCC не се виждат.</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.leads') }}">@include('admin.icon', ['name' => 'back']) Назад</a>
        </div>
    </div>

    @if ($leads->isEmpty())
        <p class="lede">Първо добави лийд.</p>
    @else
        <form method="POST" action="{{ route('admin.leads.send.store') }}" id="lead-mail">
            @csrf
            <div class="card">
                <div class="picks">
                    <div>
                        <label for="cc">CC</label>
                        <select id="cc" name="cc[]" multiple size="10">
                            @foreach ($leads as $lead)
                                <option value="{{ $lead->id }}" @selected(in_array($lead->id, array_map('intval', (array) old('cc', [])), true))>{{ $lead->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="bcc">BCC</label>
                        <select id="bcc" name="bcc[]" multiple size="10">
                            @foreach ($leads as $lead)
                                <option value="{{ $lead->id }}" @selected(in_array($lead->id, array_map('intval', (array) old('bcc', [])), true))>{{ $lead->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label for="subject">Тема</label>
                <input id="subject" name="subject" value="{{ old('subject') }}" maxlength="180" required>
            </div>

            <div class="card letter">
                <p class="letter-mark">Kostaa</p>
                <div class="editor-bar">
                    <button type="button" data-cmd="bold">Удебелен</button>
                    <button type="button" data-cmd="italic">Курсив</button>
                    <button type="button" data-cmd="insertUnorderedList">Списък</button>
                    <button type="button" data-cmd="createLink">Връзка</button>
                    <button type="button" data-cmd="insertImage">Снимка</button>
                </div>
                <div id="letter-body" class="editor" contenteditable="true">{!! \App\Support\MailHtml::clean((string) old('body', '')) !!}</div>
                <input type="hidden" name="body" id="letter-input">
                <p class="letter-foot"><a href="https://kostaa.space">kostaa.space</a></p>
            </div>

            <div class="form-actions">
                <button type="submit">Изпрати</button>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('lead-mail');
            var editor = document.getElementById('letter-body');
            var input = document.getElementById('letter-input');
            if (!form || !editor || !input) return;
            document.querySelectorAll('.editor-bar button').forEach(function (button) {
                button.addEventListener('click', function () {
                    editor.focus();
                    var command = button.getAttribute('data-cmd');
                    if (command === 'createLink') {
                        var url = window.prompt('Адрес на връзката', 'https://');
                        if (url) document.execCommand('createLink', false, url);
                        return;
                    }
                    if (command === 'insertImage') {
                        var src = window.prompt('Адрес на снимката', 'https://');
                        if (src) document.execCommand('insertImage', false, src);
                        return;
                    }
                    document.execCommand(command, false, null);
                });
            });
            form.addEventListener('submit', function () {
                input.value = editor.innerHTML;
            });
        })();
    </script>
@endpush
