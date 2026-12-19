{{-- One field of a content type in the entry editor. --}}
@php($name = 'fields['.$field->key.']')
@php($id = 'field-'.$field->key)
@php($value = old('fields.'.$field->key, $value))
<div class="field">
    @if ($field->type === 'checkbox')
        <label class="checkbox">
            <input type="hidden" name="{{ $name }}" value="0">
            <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value)>
            {{ $field->label }}
        </label>
    @else
        <label for="{{ $id }}">{{ $field->label }}@if ($field->required) <span class="muted">*</span>@endif</label>
        @switch($field->type)
            @case('textarea')
            @case('markdown')
                <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $field->type === 'markdown' ? 8 : 4 }}" @required($field->required)>{{ $value }}</textarea>
                @break
            @case('select')
                <select id="{{ $id }}" name="{{ $name }}" @required($field->required)>
                    <option value="">–</option>
                    @foreach ($field->options as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                    @endforeach
                </select>
                @break
            @case('image')
                <input id="{{ $id }}" name="{{ $name }}" type="text" value="{{ $value }}" placeholder="/media/…" @required($field->required)>
                <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#{{ $id }}">{{ __('admin.media.choose') }}</button>
                @break
            @default
                <input id="{{ $id }}" name="{{ $name }}" @required($field->required)
                    type="{{ ['number' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'url' => 'text', 'email' => 'email'][$field->type] ?? 'text' }}"
                    @if ($field->type === 'number') step="any" @endif
                    value="{{ $value }}">
        @endswitch
    @endif
    @error('fields.'.$field->key)
        <div class="error">{{ $message }}</div>
    @else
        @if ($field->hint)<div class="hint">{{ $field->hint }}</div>@endif
        @if ($field->type === 'markdown')<div class="hint">{{ __('admin.blocks.ui.markdown_hint') }}</div>@endif
    @enderror
</div>
