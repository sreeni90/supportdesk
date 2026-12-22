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
    @if (count($workspaces) > 0)
        <section aria-labelledby="workspace-heading">
            <h2 id="workspace-heading" class="section-title">Agent workspaces</h2>
            <ul class="panel ticket-list">
                @foreach ($workspaces as $workspace)
                    <li>
                        <a class="ticket-row" href="{{ route('agent.index', $workspace->slug) }}">
                            <strong>{{ $workspace->name }}</strong>
                            <span>Open ticket queue →</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $workspaces->links() }}
        </section>
    @endif
</x-layout>
