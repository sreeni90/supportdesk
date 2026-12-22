<x-layout :title="$ticket->subject">
    <a class="back-link" href="{{ route('portal.index', $site->slug) }}">← Your requests</a>
    <div class="page-heading ticket-heading">
        <div>
            <p class="eyebrow">{{ $site->name }}</p>
            <h1>{{ $ticket->subject }}</h1>
            <p class="ticket-reference">Request {{ $ticket->reference }}</p>
        </div>
        <span class="status status-{{ $ticket->state }}">{{ str($ticket->state)->replace('_', ' ')->headline() }}</span>
    </div>

    <section aria-labelledby="conversation-heading">
        <h2 id="conversation-heading" class="section-title">Conversation</h2>
        <ol class="conversation">
            @foreach ($messages as $message)
                <li class="panel message">
                    <time datetime="{{ $message->created_at->toAtomString() }}">{{ $message->created_at->format('M j, Y · H:i') }} UTC</time>
                    <p>{{ $message->body }}</p>
                </li>
            @endforeach
        </ol>
    </section>
</x-layout>
