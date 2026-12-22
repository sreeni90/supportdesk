@props(['title'])
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title>{{ $title }} · SupportDesk</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main" class="skip-link">Skip to content</a>
    <header class="site-header">
        <div class="shell header-inner">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <path d="M5 6.5h14a1.5 1.5 0 0 1 1.5 1.5v8a1.5 1.5 0 0 1-1.5 1.5H10l-4 3v-3H5A1.5 1.5 0 0 1 3.5 16V8A1.5 1.5 0 0 1 5 6.5Z"/>
                        <path d="M8 11h8m-8 3h5"/>
                    </svg>
                </span>
                SupportDesk
            </a>
            @auth
                <div class="header-actions">
                @if (auth()->user()->hasVerifiedEmail())
                    <a class="quiet-button" href="{{ route('profile.show') }}">Profile</a>
                @endif
                <form action="{{ route('logout') }}" method="post">
                    @csrf
                    <button class="quiet-button" type="submit">Sign out</button>
                </form>
                </div>
            @else
                @unless(request()->routeIs('login'))
                    <a class="quiet-button" href="{{ route('login') }}">Sign in</a>
                @endunless
            @endauth
        </div>
    </header>

    <main class="shell main" id="main" tabindex="-1">
        @if ($errors->any())
            <div class="alert" role="alert">
                <p>Check the following and try again.</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{ $slot }}
    </main>
</body>
</html>
