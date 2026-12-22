@php
    [$title, $action, $submit] = match ($screen) {
        'login' => ['Sign in', 'login.store', 'Sign in'],
        'register' => ['Create an account', 'register.store', 'Create account'],
        'forgot' => ['Reset your password', 'password.email', 'Send reset link'],
        'reset' => ['Choose a new password', 'password.update', 'Save new password'],
        'confirm' => ['Confirm your password', 'password.confirm.store', 'Confirm password'],
    };
@endphp

<x-layout :title="$title">
    <section class="narrow">
        <h1>{{ $title }}</h1>
        @if ($screen === 'forgot')
            <p>Enter the email address you use to sign in.</p>
        @endif
        <div class="panel auth-panel">
            @if (session('status'))
                <p role="status" class="notice">{{ session('status') }}</p>
            @endif
            <form action="{{ route($action) }}" method="post" class="form">
                @csrf
                @if ($screen === 'reset')
                    <input type="hidden" name="token" value="{{ $request->route('token') }}">
                @endif
                @if ($screen === 'register')
                    <x-field label="Name" name="name" autocomplete="name" required maxlength="255" />
                @endif
                @unless ($screen === 'confirm')
                    <x-field label="Email address" name="email" type="email" autocomplete="email"
                        :value="$screen === 'reset' ? $request->query('email') : null" required maxlength="255" />
                @endunless
                @unless ($screen === 'forgot')
                    <x-field label="Password" name="password" type="password"
                        :autocomplete="in_array($screen, ['register', 'reset'], true) ? 'new-password' : 'current-password'" required />
                @endunless
                @if (in_array($screen, ['register', 'reset'], true))
                    <p class="hint">Use at least 12 characters.</p>
                    <x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
                @endif
                <button type="submit" class="button">{{ $submit }}</button>
            </form>
        </div>
        @if ($screen === 'login')
            <div class="actions auth-links">
                @if (Route::has('register'))
                    <a href="{{ route('register') }}">Create an account</a>
                @endif
                <a href="{{ route('password.request') }}">Forgot password?</a>
            </div>
        @elseif (in_array($screen, ['register', 'forgot', 'reset'], true))
            <p class="auth-links"><a href="{{ route('login') }}">Back to sign in</a></p>
        @endif
    </section>
</x-layout>
