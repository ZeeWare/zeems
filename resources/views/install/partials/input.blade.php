@php($id = $id ?? $name)
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type ?? 'text' }}"
        value="{{ ($type ?? 'text') === 'password' ? '' : old($name, $value ?? '') }}"
        @if (! empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
        @if (! empty($required)) required @endif
        @error($name) aria-invalid="true" @enderror
    >
    @error($name)
        <div class="error">{{ $message }}</div>
    @else
        @if (! empty($hint))<div class="hint">{{ $hint }}</div>@endif
    @enderror
</div>
