<x-layout :title="$ticket->subject">
    <a class="back-link" href="{{ route('agent.index', $workspace->slug) }}">← Ticket queue</a>
    <div class="page-heading ticket-heading">
        <div>
            <p class="eyebrow">{{ $workspace->name }}</p>
            <h1>{{ $ticket->subject }}</h1>
            <p class="ticket-reference">Request {{ $ticket->reference }}</p>
        </div>
        <span class="status status-{{ $ticket->state }}">{{ $stateLabel }}</span>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <div class="agent-detail">
        <section aria-labelledby="conversation-heading">
            <h2 id="conversation-heading" class="section-title">Conversation</h2>
            <ol class="conversation">
                @foreach ($messages as $message)
                    <li @class(['panel message', 'internal-message' => $message->visibility === 'internal'])>
                        @if ($message->visibility === 'internal')
                            <strong class="internal-label"><span aria-hidden="true">▣</span> Internal note</strong>
                        @endif
                        <time datetime="{{ $message->created_at->toAtomString() }}">{{ $message->created_at->copy()->setTimezone(auth()->user()->timezone ?? 'UTC')->format('M j, Y · H:i T') }}</time>
                        <p>{{ $message->body }}</p>
                        <x-message-files :files="$message->attachments" />
                    </li>
                @endforeach
            </ol>
            @if ($ticket->state !== 'closed')
                <x-message-form kind="reply" :uploads="$uploads" :templates="$templates" :action="route('agent.reply', [$workspace->slug, $ticket->id])" />
            @endif
            <x-message-form kind="note" :uploads="$uploads" :action="route('agent.note', [$workspace->slug, $ticket->id])" />
        </section>

        <section aria-labelledby="routing-heading">
            <h2 id="routing-heading" class="section-title">Routing</h2>
            <div class="panel routing-panel">
                <dl>
                    <div><dt>Department</dt><dd>{{ $ticket->department->name }}</dd></div>
                    <div><dt>Assignee</dt><dd>{{ $ticket->assignee?->name ?? 'Unassigned' }}</dd></div>
                    <div><dt>Priority</dt><dd>{{ $priorityLabel }}</dd></div>
                    @if ($ticket->first_reply_due_at)
                        <div><dt>First-response deadline</dt><dd><x-first-response :ticket="$ticket" :as-of="$asOf" /></dd></div>
                    @endif
                </dl>

                <form class="form" method="post" action="{{ route('agent.priority', [$workspace->slug, $ticket->id]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="from_priority" value="{{ $ticket->priority }}">
                    <div class="field">
                        <label for="ticket-priority">Change priority</label>
                        <select id="ticket-priority" name="priority">
                            @foreach (\App\Models\Ticket::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected($ticket->priority === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="quiet-button" type="submit">Save priority</button>
                </form>

                @if ($ticket->nextStates())
                    <form class="form" method="post" action="{{ route('agent.state', [$workspace->slug, $ticket->id]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="from_state" value="{{ $ticket->state }}">
                        <div class="field">
                            <label for="ticket-state">Change status</label>
                            <select required id="ticket-state" name="state">
                                <option value="">Choose a status</option>
                                @foreach ($ticket->nextStates() as $state)
                                    <option value="{{ $state }}">{{ \App\Models\Ticket::STATES[$state] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="quiet-button" type="submit">Save status</button>
                    </form>
                @endif

                @if ($canRoute)
                    <form class="form" method="post" action="{{ route('agent.assign', [$workspace->slug, $ticket->id]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="routing_version" value="{{ $ticket->routing_version }}">
                        <div class="field">
                            <label for="department_id">Move to department</label>
                            <select name="department_id" id="department_id" required>
                                <option value="">Choose a department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" @selected($ticket->department_id === $department->id)>{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="quiet-button" type="submit">Save department</button>
                    </form>
                    <form class="form" method="post" action="{{ route('agent.assign', [$workspace->slug, $ticket->id]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="department_id" value="{{ $ticket->department_id }}">
                        <input type="hidden" name="routing_version" value="{{ $ticket->routing_version }}">
                        <div class="field">
                            <label for="assignee_id">Assign agent</label>
                            <select name="assignee_id" id="assignee_id">
                                <option value="">Unassigned</option>
                                @if ($ticket->assignee_id !== null && ! $agents->contains('id', $ticket->assignee_id))
                                    <option value="{{ $ticket->assignee_id }}" selected disabled>{{ $ticket->assignee->name }} (unavailable)</option>
                                @endif
                                @foreach ($agents as $agent)
                                    <option value="{{ $agent->id }}" @selected($ticket->assignee_id === (int) $agent->id)>{{ $agent->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="quiet-button" type="submit">Save assignee</button>
                    </form>
                @endif
            </div>
        </section>
    </div>
</x-layout>
