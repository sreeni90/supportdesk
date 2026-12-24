<x-layout :title="'Reply email · '.$workspace->name">
    <a class="back-link" href="{{ route('agent.admin', $workspace->slug) }}">← Workspace settings</a>
    <div class="page-heading">
        <div>
            <p class="eyebrow">{{ $workspace->name }}</p>
            <h1>Reply email</h1>
        </div>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    @if ($deliveries->isEmpty())
        <div class="panel empty-state">
            <h2>No pending or failed delivery</h2>
            <p>Reply emails that need attention will appear here.</p>
        </div>
    @else
        <ul class="panel ticket-list delivery-list" aria-label="Pending and failed reply email">
            @foreach ($deliveries as $delivery)
                <li class="delivery-row">
                    <div>
                        <a class="ticket-reference" href="{{ route('agent.show', [$workspace->slug, $delivery->ticket_id]) }}">{{ $delivery->reference }}</a>
                        <p class="queue-meta">{{ $delivery->tries }} {{ Str::plural('attempt', $delivery->tries) }}</p>
                        @if ($delivery->state === 'pending')
                            <p class="queue-meta">
                                Next scheduled attempt
                                <time datetime="{{ Illuminate\Support\Carbon::parse($delivery->next_try_at, 'UTC')->toAtomString() }}">
                                    {{ Illuminate\Support\Carbon::parse($delivery->next_try_at, 'UTC')->setTimezone(auth()->user()->timezone ?? 'UTC')->format('M j, H:i T') }}
                                </time>
                            </p>
                        @elseif ($delivery->last_error_code === 'recipient_unavailable')
                            <p class="queue-meta">The verified recipient is unavailable.</p>
                        @endif
                    </div>
                    <span class="status">{{ ucfirst($delivery->state) }}</span>
                    @if ($retryable->has($delivery->id))
                        <form method="post" action="{{ route('agent.deliveries.retry', [$workspace->slug, $delivery->id]) }}">
                            @csrf
                            <input type="hidden" name="tries" value="{{ $delivery->tries }}">
                            <button class="quiet-button" type="submit" aria-label="Retry email for ticket {{ $delivery->reference }}">Retry email</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $deliveries->links() }}
    @endif
</x-layout>
