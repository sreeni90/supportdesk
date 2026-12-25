<x-layout :title="'Settings · '.$ws->name">
    <a class="back-link" href="{{ route('agent.index', $ws->slug) }}">← Ticket queue</a>
    <div class="page-heading"><div><p class="eyebrow">{{ $ws->name }}</p><h1>Workspace settings</h1></div></div>

    <div class="actions">
        <a class="quiet-button" href="{{ route('agent.sla.index', $ws->slug) }}">First-response SLAs</a>
        @if ((int) $ws->owner_user_id === auth()->id())
            <a class="quiet-button" href="{{ route('workspace.members', $ws->slug) }}">Manage members</a>
        @endif
        <form method="post" action="{{ route('workspace.mail', $ws->slug) }}">
            @csrf
            <button class="quiet-button" type="submit">Send me a test email</button>
        </form>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <section class="panel message" aria-labelledby="metrics">
        <h2 id="metrics" class="section-title">Workload</h2>
        <dl class="filter-fields">
            <div><dt>Open or pending</dt><dd>{{ $open }}</dd></div>
            <div><dt>Average first reply</dt><dd>{{ $average === null ? '—' : number_format($average / 60, 1).' min' }}</dd></div>
            <div><dt>Tickets with agent replies</dt><dd>{{ $samples }}</dd></div>
            <div>
                <dt><a href="{{ route('agent.deliveries.index', $ws->slug) }}">Emails awaiting delivery or failed</a></dt>
                <dd>{{ $pending }}</dd>
            </div>
        </dl>
    </section>

    <section class="panel message composer" aria-labelledby="departments">
        <h2 id="departments" class="section-title">Departments</h2>
        <form class="form" action="{{ route('agent.department', $ws->slug) }}" method="post">
            @csrf
            <x-field name="name" label="New department name" required maxlength="120" />
            <button class="button" type="submit">Create department</button>
        </form>
    </section>

    <section class="panel message composer" aria-labelledby="agents">
        <h2 id="agents" class="section-title">Department agents</h2>
        <form class="form" action="{{ route('agent.department.agent', $ws->slug) }}" method="post">
            @csrf
            <div class="field">
                <label for="agent-department">Department</label>
                <select name="department_id" id="agent-department" required>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-field name="email" label="Workspace member email" type="email" required />
            <button class="button" type="submit">Add agent</button>
        </form>
    </section>

    <section class="panel message composer" aria-labelledby="templates">
        <h2 id="templates" class="section-title">Canned replies</h2>
        @foreach ($replies as $reply)
            <details class="template-setting">
                <summary>{{ $reply->title }} · {{ $reply->enabled ? 'Enabled' : 'Disabled' }}</summary>
                <x-template-form :ws="$ws" :departments="$departments" :reply="$reply" />
            </details>
        @endforeach
        {{ $replies->links() }}
        <h3 class="section-title">New canned reply</h3>
        <x-template-form :ws="$ws" :departments="$departments" />
    </section>
</x-layout>
