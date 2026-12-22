<x-layout title="Verify your email">
    <section class="narrow">
        <h1>Verify your email</h1>
        <p>Open the verification link sent to {{ auth()->user()->email }} to continue.</p>
        @if (session('status') === 'verification-link-sent')
            <p class="notice" role="status">A new verification link is on its way.</p>
        @endif
        <form action="{{ route('verification.send') }}" method="post" class="actions">
            @csrf
            <button type="submit" class="button">Resend verification link</button>
        </form>
    </section>
</x-layout>
