@props(['ws', 'departments', 'reply' => null])
@php($suffix = $reply->id ?? 'new')
<form class="form" method="post" action="{{ $reply ? route('agent.template.update', [$ws->slug, $reply->id]) : route('agent.template.create', $ws->slug) }}">
    @csrf
    @if ($reply)
        @method('PATCH')
    @endif
    <div class="field">
        <label for="template-department-{{ $suffix }}">Department</label>
        <select id="template-department-{{ $suffix }}" name="department_id" required>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected($department->id == ($reply->department_id ?? null))>{{ $department->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="template-title-{{ $suffix }}">Title</label>
        <input id="template-title-{{ $suffix }}" name="title" value="{{ $reply->title ?? '' }}" maxlength="120" required>
    </div>
    <div class="field">
        <label for="template-body-{{ $suffix }}">Reply text</label>
        <textarea id="template-body-{{ $suffix }}" name="body" maxlength="10000" rows="4" required>{{ $reply->body ?? '' }}</textarea>
    </div>
    <input type="hidden" name="enabled" value="0">
    <label class="confirmation"><input type="checkbox" name="enabled" value="1" @checked($reply->enabled ?? true)> Enabled</label>
    <button type="submit" class="button">Save canned reply</button>
</form>
