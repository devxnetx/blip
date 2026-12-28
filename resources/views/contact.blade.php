@extends('layouts.site', ['full' => true])
@include('partials.pages-css')

@section('content')
    <div class="page contact">
        <header class="page-head">
            <h1>Пиши ни</h1>
            <p>Грешка на картата, пин за махане, твое събитие или партньорство. Отговаряме на имейла, който оставиш.</p>
            <ul class="contact-links">
                @foreach ($social as $row)
                    <li><a href="{{ $row['url'] }}" rel="noopener noreferrer" target="_blank">{{ $row['label'] }}</a></li>
                @endforeach
            </ul>
        </header>

        <div>
            @if (session('status'))
                <p class="notice" role="status">{{ session('status') }}</p>
            @endif

            <form class="contact-form" method="POST" action="{{ route('contact.store') }}">
                @csrf
                <div class="hp" aria-hidden="true">
                    <label for="company">Компания</label>
                    <input id="company" name="company" tabindex="-1" autocomplete="off">
                </div>

                <fieldset>
                    <legend>За какво е?</legend>
                    <div class="reasons">
                        @foreach ($reasons as $value => $label)
                            <label><input type="radio" name="reason" value="{{ $value }}" required @checked(old('reason') === $value)><span>{{ $label }}</span></label>
                        @endforeach
                    </div>
                    @error('reason')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div class="field">
                    <label for="message">Съобщение</label>
                    <textarea id="message" name="message" maxlength="2000" rows="6" required>{{ old('message') }}</textarea>
                    @error('message')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="field-pair">
                    <div class="field">
                        <label for="name">Име</label>
                        <input id="name" name="name" value="{{ old('name') }}" maxlength="80" autocomplete="name" required>
                        @error('name')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="email">Имейл</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="160" autocomplete="email" required>
                        @error('email')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="contact-end">
                    <div class="field is-check">
                        <label for="check">Колко е {{ $check['prompt'] }}?</label>
                        <input id="check" name="check" value="{{ old('check') }}" inputmode="numeric" autocomplete="off" maxlength="8" required aria-describedby="check-why">
                        <input type="hidden" name="check_token" value="{{ $check['token'] }}">
                    </div>
                    <button class="solid" type="submit">Изпрати</button>
                </div>
                <p class="check-hint" id="check-why">Сметката спира автоматичните съобщения.</p>
                @error('check')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </form>
        </div>
    </div>
@endsection
