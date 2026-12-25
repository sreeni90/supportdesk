<x-layout :title="'Ticket queue · '.$workspace->name">
    <div class="page-heading">
        <div>
            <p class="eyebrow">{{ $workspace->name }}</p>
            <h1>Ticket queue</h1>
        </div>
        <div class="actions">
            @if ($canRoute)
                <a class="quiet-button" href="{{ route('agent.admin', $workspace->slug) }}">Settings</a>
            @endif
            <a class="quiet-button" href="{{ route('portal.index', $workspace->slug) }}">Customer portal</a>
        </div>
    </div>

    <form class="panel queue-filters" method="get" action="{{ route('agent.index', $workspace->slug) }}">
        <div class="queue-search">
            <x-field label="Search tickets" name="q" type="search" :value="$filters['q'] ?? null"
                maxlength="120" placeholder="Subject or reference" />
            <div class="field">
                <label for="sort">Sort</label>
                <select id="sort" name="sort">
                    <option value="recent" @selected(($filters['sort'] ?? 'recent') === 'recent')>Latest activity</option>
                    <option value="priority" @selected(($filters['sort'] ?? null) === 'priority')>Highest priority</option>
                    <option value="deadline" @selected(($filters['sort'] ?? null) === 'deadline')>Earliest reply deadline</option>
                    <option value="oldest" @selected(($filters['sort'] ?? null) === 'oldest')>Oldest opened</option>
                </select>
            </div>
        </div>
        <div class="filter-fields">
            <div class="field">
                <label for="department">Department</label>
                <select id="department" name="department">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(($filters['department'] ?? null) == $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="assignee">Assignee</label>
                <select id="assignee" name="assignee">
                    <option value="">All assignees</option>
                    <option value="me" @selected(($filters['assignee'] ?? null) === 'me')>Assigned to me</option>
                    <option value="unassigned" @selected(($filters['assignee'] ?? null) === 'unassigned')>Unassigned</option>
                    @foreach ($agents as $agent)
                        <option value="{{ $agent->id }}" @selected(($filters['assignee'] ?? null) == $agent->id)>{{ $agent->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="priority">Priority</label>
                <select id="priority" name="priority">
                    <option value="">All priorities</option>
                    @foreach ($priorities as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['priority'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="state">Status</label>
                <select id="state" name="state">
                    <option value="">All statuses</option>
                    @foreach ($states as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['state'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="sla">First-response SLA</label>
                <select id="sla" name="sla">
                    <option value="">All deadlines</option>
                    @foreach ($slaFilters as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['sla'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="actions">
            <button class="button" type="submit">Apply filters</button>
            <a class="quiet-button" href="{{ route('agent.index', $workspace->slug) }}">Clear</a>
        </div>
    </form>

    <div class="queue-summary">
        <p>{{ $tickets->total() }} {{ Str::plural('ticket', $tickets->total()) }}</p>
        @if (($filters['assignee'] ?? null) !== 'unassigned')
            <a href="{{ route('agent.index', [$workspace->slug, ...array_replace($filters, ['assignee' => 'unassigned'])]) }}">{{ $unassignedCount }} unassigned</a>
        @endif
    </div>

    @if ($tickets->isEmpty())
        <div class="panel empty-state">
            <h2>No tickets found</h2>
            <p>Tickets in your departments that match these filters will appear here.</p>
        </div>
    @else
        <ul class="panel ticket-list" aria-label="Ticket queue">
            @foreach ($tickets as $ticket)
                <li>
                    <a class="ticket-row" href="{{ route('agent.show', [$workspace->slug, $ticket->id]) }}">
                        <div>
                            <strong>{{ $ticket->subject }}</strong>
                            <span class="ticket-reference">{{ $ticket->reference }}</span>
                            <p class="queue-meta">{{ $ticket->department->name }} · {{ $ticket->assignee?->name ?? 'Unassigned' }} · {{ $priorities[$ticket->priority] }} priority</p>
                        </div>
                        <div class="ticket-statuses">
                            <span class="status status-{{ $ticket->state }}">{{ $states[$ticket->state] }}</span>
                            <x-first-response :ticket="$ticket" :as-of="$asOf" />
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $tickets->links() }}
    @endif
</x-layout>
