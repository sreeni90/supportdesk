@props(['label', 'name', 'type' => 'text', 'value' => null, 'autocomplete' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
        @if($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes }}>
    @error($name)
        <p id="{{ $name }}-error" class="field-error">{{ $message }}</p>
    @enderror
</div>
