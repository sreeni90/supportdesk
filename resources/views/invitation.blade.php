<x-layout title="Accept workspace invitation">
    <section class="narrow" data-invitation>
        <h1>Accept workspace invitation</h1>
        <p>Sign in with the verified address that received the invitation.</p>
        @guest
            <a class="button" href="{{ route('login') }}">Sign in</a>
        @elseif (! auth()->user()->hasVerifiedEmail())
            <a class="button" href="{{ route('verification.notice') }}">Verify your email</a>
        @else
        <form class="form panel auth-panel" method="post" action="{{ route('invitation.accept') }}">
            @csrf
            <x-field label="Invitation code" name="token" required maxlength="64" autocomplete="off" />
            <button class="button">Join workspace</button>
        </form>
        @endguest
    </section>
</x-layout>
