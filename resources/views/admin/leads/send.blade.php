@extends('admin.layout')

@section('title', 'Изпрати писмо')

@section('content')
    <div class="page-head">
        <div>
            <h1>Изпрати писмо</h1>
            <p class="lede">До вижда останалите в До и в копие. Скритото копие остава скрито. Бялата кутия е писмото, което тръгва.</p>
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
            <div class="card compose">
                @foreach ([
                    'to' => 'До',
                    'cc' => 'Копие',
                    'bcc' => 'Скрито',
                ] as $name => $label)
                    <div class="mail-row">
                        <label for="{{ $name }}-search">{{ $label }}</label>
                        <div class="pick" data-pick="{{ $name }}">
                            <input id="{{ $name }}-search" class="pick-search" type="text" placeholder="Име или имейл" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list">
                            <div class="pick-menu" hidden></div>
                        </div>
                    </div>
                @endforeach
                <div class="mail-row">
                    <label for="subject">Тема</label>
                    <input id="subject" name="subject" value="{{ old('subject') }}" maxlength="180" required placeholder="Тема на писмото">
                </div>

                <div class="letter">
                    <div class="letter-head">
                        <img src="{{ asset('brand/logo-h-256.png') }}" alt="Kostaa" width="180" height="68">
                    </div>
                    <div class="letter-rule"></div>
                    <div class="letter-bar">
                        <button type="button" data-cmd="bold">Удебелен</button>
                        <button type="button" data-cmd="italic">Курсив</button>
                        <button type="button" data-cmd="insertUnorderedList">Списък</button>
                        <button type="button" data-cmd="createLink">Връзка</button>
                        <button type="button" data-cmd="insertImage">Снимка</button>
                    </div>
                    <div id="letter-body" class="editor" contenteditable="true" role="textbox" aria-label="Текст на писмото">{!! \App\Support\MailHtml::clean((string) old('body', '')) !!}</div>
                    <input type="hidden" name="body" id="letter-input">
                    <p class="letter-foot">Kostaa е картата за това, което се случва сега.<br><a href="https://kostaa.space">kostaa.space</a></p>
                </div>

                <div class="form-actions">
                    <button type="submit">Изпрати</button>
                </div>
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

            var people = @json($leads->map(fn ($lead) => ['id' => $lead->id, 'name' => $lead->name, 'email' => $lead->email])->values());
            var initial = {
                to: @json(array_values(array_map('intval', (array) old('to', [])))),
                cc: @json(array_values(array_map('intval', (array) old('cc', [])))),
                bcc: @json(array_values(array_map('intval', (array) old('bcc', []))))
            };
            var picks = {};

            function person(id) {
                return people.find(function (item) { return item.id === id; });
            }

            function usedIds(except) {
                var ids = {};
                Object.keys(picks).forEach(function (name) {
                    if (name === except) return;
                    picks[name].ids.forEach(function (id) { ids[id] = true; });
                });
                return ids;
            }

            function closeMenus(except) {
                document.querySelectorAll('.pick').forEach(function (root) {
                    if (root === except) return;
                    var menu = root.querySelector('.pick-menu');
                    var field = root.querySelector('.pick-search');
                    menu.hidden = true;
                    field.setAttribute('aria-expanded', 'false');
                });
            }

            function mount(name) {
                var root = form.querySelector('[data-pick="' + name + '"]');
                var field = root.querySelector('.pick-search');
                var menu = root.querySelector('.pick-menu');
                var state = { ids: initial[name].filter(person), root: root, field: field, menu: menu, cursor: 0 };
                picks[name] = state;

                function paint() {
                    root.querySelectorAll('.chip, input[type="hidden"]').forEach(function (node) { node.remove(); });
                    state.ids.forEach(function (id) {
                        var item = person(id);
                        if (!item) return;
                        var chip = document.createElement('span');
                        chip.className = 'chip';
                        chip.title = item.email;
                        var text = document.createElement('span');
                        text.textContent = item.name;
                        var remove = document.createElement('button');
                        remove.type = 'button';
                        remove.setAttribute('aria-label', 'Махни ' + item.name);
                        remove.textContent = '×';
                        remove.addEventListener('click', function () {
                            state.ids = state.ids.filter(function (kept) { return kept !== id; });
                            paint();
                            field.focus();
                        });
                        chip.append(text, remove);
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = name + '[]';
                        hidden.value = String(id);
                        root.insertBefore(chip, field);
                        root.insertBefore(hidden, field);
                    });
                }

                function openMenu() {
                    var query = field.value.trim().toLowerCase();
                    var taken = usedIds(name);
                    var matches = people.filter(function (item) {
                        if (taken[item.id] || state.ids.indexOf(item.id) !== -1) return false;
                        return item.name.toLowerCase().indexOf(query) !== -1 || item.email.toLowerCase().indexOf(query) !== -1;
                    });
                    if (state.cursor >= matches.length) state.cursor = 0;
                    menu.innerHTML = '';
                    if (!matches.length) {
                        var empty = document.createElement('p');
                        empty.textContent = people.length ? 'Няма човек с това име.' : 'Няма лийдове.';
                        menu.appendChild(empty);
                    }
                    matches.forEach(function (item, index) {
                        var option = document.createElement('button');
                        option.type = 'button';
                        option.setAttribute('role', 'option');
                        if (index === state.cursor) option.className = 'on';
                        var strong = document.createElement('span');
                        strong.textContent = item.name;
                        var email = document.createElement('small');
                        email.textContent = item.email;
                        option.append(strong, email);
                        option.addEventListener('mousedown', function (event) { event.preventDefault(); });
                        option.addEventListener('click', function () { choose(item.id); });
                        menu.appendChild(option);
                    });
                    state.matches = matches;
                    menu.hidden = false;
                    field.setAttribute('aria-expanded', 'true');
                    closeMenus(root);
                }

                function choose(id) {
                    if (state.ids.indexOf(id) === -1) state.ids.push(id);
                    field.value = '';
                    state.cursor = 0;
                    paint();
                    menu.hidden = true;
                    field.setAttribute('aria-expanded', 'false');
                    field.focus();
                }

                field.addEventListener('focus', function () { state.cursor = 0; openMenu(); });
                field.addEventListener('input', function () { state.cursor = 0; openMenu(); });
                field.addEventListener('keydown', function (event) {
                    var matches = state.matches || [];
                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        state.cursor = Math.min(state.cursor + 1, Math.max(matches.length - 1, 0));
                        openMenu();
                    } else if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        state.cursor = Math.max(state.cursor - 1, 0);
                        openMenu();
                    } else if (event.key === 'Enter') {
                        event.preventDefault();
                        if (matches[state.cursor]) choose(matches[state.cursor].id);
                    } else if (event.key === 'Escape') {
                        menu.hidden = true;
                        field.setAttribute('aria-expanded', 'false');
                    } else if (event.key === 'Backspace' && field.value === '' && state.ids.length) {
                        state.ids.pop();
                        paint();
                    }
                });

                paint();
            }

            mount('to');
            mount('cc');
            mount('bcc');

            document.addEventListener('click', function (event) {
                if (!event.target.closest('.pick')) closeMenus(null);
            });

            form.querySelectorAll('.letter-bar button').forEach(function (button) {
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
