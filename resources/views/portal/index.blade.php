<x-layout :title="$site->name">
    <div class="page-heading">
        <div>
            <p class="eyebrow">{{ $site->name }}</p>
            <h1>Your requests</h1>
        </div>
        <a class="button" href="{{ route('portal.create', $site->slug) }}">New request</a>
    </div>

    @if ($tickets->isEmpty())
        <div class="panel empty-state">
            <h2>No requests yet</h2>
            <p>When you contact support, your requests will appear here.</p>
        </div>
    @else
        <ul class="panel ticket-list" aria-label="Support requests">
            @foreach ($tickets as $ticket)
                <li>
                    <a class="ticket-row" href="{{ route('portal.show', [$site->slug, $ticket->reference]) }}">
                        <div>
                            <strong>{{ $ticket->subject }}</strong>
                            <span class="ticket-reference">{{ $ticket->reference }}</span>
                        </div>
                        <span class="status status-{{ $ticket->state }}">{{ str($ticket->state)->replace('_', ' ')->headline() }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $tickets->links() }}
    @endif
</x-layout>
