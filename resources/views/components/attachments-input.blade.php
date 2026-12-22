@props(['id', 'uploads'])
@if ($uploads)
    <div class="field">
        <label for="{{ $id }}">Attachments</label>
        <input id="{{ $id }}" type="file" name="attachments[]" multiple accept="image/png,image/jpeg,image/webp,application/pdf" aria-describedby="{{ $id }}-hint">
        <p id="{{ $id }}-hint" class="hint">Up to three PNG, JPEG, WebP, or PDF files. 2 MB each.</p>
    </div>
@endif
