@props(['action', 'kind', 'uploads', 'templates' => []])
@php
    $labels = [
        'customer' => ['Reply', 'Send reply'],
        'reply' => ['Public reply', 'Send public reply'],
        'note' => ['Internal note', 'Save internal note'],
    ];
    [$section, $button] = $labels[$kind];
@endphp
<section class="panel message composer" aria-labelledby="{{ $kind }}-heading">
    <h2 id="{{ $kind }}-heading" class="section-title">{{ $section }}</h2>
    <form class="form" method="post" enctype="multipart/form-data" action="{{ $action }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
        <input type="hidden" name="composer" value="{{ $kind }}">
        @if (count($templates))
            <div class="field" data-canned-picker hidden>
                <label for="{{ $kind }}-template">Canned reply</label>
                <select id="{{ $kind }}-template">
                    <option value="">Choose a reply</option>
                    @foreach ($templates as $template)
                        <option value="{{ $template->body }}">{{ $template->title }}</option>
                    @endforeach
                </select>
                <button class="quiet-button" type="button" data-insert-canned>Insert into draft</button>
            </div>
        @endif
        <div class="field">
            <label for="{{ $kind }}-body">Message</label>
            <textarea id="{{ $kind }}-body" name="body" rows="4" maxlength="10000" required data-message-draft>{{ old('composer') === $kind ? old('body') : '' }}</textarea>
        </div>
        <x-attachments-input :id="$kind.'-files'" :uploads="$uploads" />
        @if ($kind === 'reply')
            <label class="confirmation"><input type="checkbox" name="confirm_public" value="1" required> The customer can see this reply and its attachments.</label>
        @endif
        <button class="{{ $kind === 'note' ? 'quiet-button' : 'button' }}" type="submit">{{ $button }}</button>
    </form>
</section>
