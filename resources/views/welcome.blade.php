<x-layout title="Home">
    <section class="intro">
        <h1>Customer support</h1>
        <p>Use the portal link provided by your support team to open or view your requests.</p>
        @guest
            <div class="actions">
                <a class="button" href="{{ route('login') }}">Sign in</a>
                @if (Route::has('register'))
                    <a class="quiet-button" href="{{ route('register') }}">Create an account</a>
                @endif
            </div>
        @endguest
    </section>
</x-layout>
