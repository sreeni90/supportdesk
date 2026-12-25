<x-layout :title="'First-response SLAs · '.$workspace->name">
    <a class="back-link" href="{{ route('agent.admin', $workspace->slug) }}">← Workspace settings</a>
    <div class="page-heading">
        <div><p class="eyebrow">{{ $workspace->name }}</p><h1>First-response SLAs</h1></div>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <section class="panel message" aria-labelledby="response-summary">
        <h2 id="response-summary" class="section-title">Workspace results</h2>
        <dl class="sla-metrics">
            <div><dt>Answered on time</dt><dd>{{ $summary->on_time }}</dd></div>
            <div><dt>Answered late</dt><dd>{{ $summary->late }}</dd></div>
            <div><dt>Overdue and awaiting reply</dt><dd>{{ $summary->overdue }}</dd></div>
            <div><dt>Awaiting reply within target</dt><dd>{{ $summary->awaiting }}</dd></div>
            <div><dt>Ended without a reply</dt><dd>{{ $summary->ended }}</dd></div>
        </dl>
    </section>

    <section class="panel message composer" aria-labelledby="response-targets">
        <h2 id="response-targets" class="section-title">Department targets</h2>
        <p class="hint">Targets apply to new tickets and use elapsed hours. Leave a target blank to turn it off. Results stay with the department where the ticket opened.</p>
        @foreach ($departments as $department)
            @php($result = $byDepartment->get($department->id))
            <details class="template-setting sla-department">
                <summary>{{ $department->name }}</summary>
                <dl class="sla-metrics">
                    <div><dt>On time</dt><dd>{{ $result->on_time ?? 0 }}</dd></div>
                    <div><dt>Late</dt><dd>{{ $result->late ?? 0 }}</dd></div>
                    <div><dt>Overdue</dt><dd>{{ $result->overdue ?? 0 }}</dd></div>
                    <div><dt>Within target</dt><dd>{{ $result->awaiting ?? 0 }}</dd></div>
                    <div><dt>Ended without a reply</dt><dd>{{ $result->ended ?? 0 }}</dd></div>
                </dl>
                <form class="form" action="{{ route('agent.sla.update', [$workspace->slug, $department->id]) }}" method="post">
                    @csrf
                    @method('PATCH')
                    <div class="field">
                        <label for="opening-priority-{{ $department->id }}">Starting priority</label>
                        <select name="opening_priority" id="opening-priority-{{ $department->id }}">
                            @foreach ($priorities as $value => $label)
                                <option value="{{ $value }}" @selected($department->opening_priority === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-fields">
                        @foreach ($priorities as $value => $label)
                            <div class="field">
                                <label for="target-{{ $department->id }}-{{ $value }}">{{ $label }} target (hours)</label>
                                <input name="hours[{{ $value }}]" id="target-{{ $department->id }}-{{ $value }}"
                                    type="number" min="1" max="720" value="{{ $department->first_response_hours[$value] ?? '' }}">
                            </div>
                        @endforeach
                    </div>
                    <button class="button" type="submit">Save targets</button>
                </form>
            </details>
        @endforeach
        {{ $departments->links() }}
    </section>
</x-layout>
