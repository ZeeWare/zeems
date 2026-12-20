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
            @case('tags')
                <input id="{{ $id }}" name="{{ $name }}" type="text" value="{{ is_array($value) ? implode(', ', $value) : $value }}" list="{{ $id }}-list" @required($field->required)>
                <datalist id="{{ $id }}-list">
                    @foreach ($contentType->usedTerms($field) as $tag)
                        <option value="{{ $tag }}">
                    @endforeach
                </datalist>
                @break
            @case('entry')
                {{-- Entries in this entry's language, and whatever it already links to (a translation keeps its source's links). --}}
                @php($choices = $field->targetType()?->entries()->where(fn ($q) => $q->where('locale', $entry->locale ?? \App\Languages\Languages::defaultCode())->orWhereIn('id', array_filter((array) $value, 'is_int')))->orderBy('title')->limit(500)->get(['id', 'locale', 'title', 'status']) ?? collect())
                @if ($field->multiple)
                    <input type="hidden" name="{{ $name }}" value="">
                    <div class="entry-choices" id="{{ $id }}">
                        @forelse ($choices as $choice)
                            <label class="checkbox">
                                <input type="checkbox" name="{{ $name }}[]" value="{{ $choice->id }}" @checked(in_array($choice->id, array_map('intval', (array) $value), true))>
                                {{ $choice->title }}@if ($choice->status !== 'published') <span class="muted small">({{ __('admin.pages.statuses.'.$choice->status) }})</span>@endif
                            </label>
                        @empty
                            <p class="muted small">{{ __('admin.content.no_entries') }}</p>
                        @endforelse
                    </div>
                @else
                    <select id="{{ $id }}" name="{{ $name }}" @required($field->required)>
                        <option value="">–</option>
                        @foreach ($choices as $choice)
                            <option value="{{ $choice->id }}" @selected((int) $value === $choice->id)>{{ $choice->title }}@if ($choice->status !== 'published') ({{ __('admin.pages.statuses.'.$choice->status) }})@endif</option>
                        @endforeach
                    </select>
                @endif
                @break
            @case('group')
                @php($rows = array_values(is_array($value) ? $value : []))
                <div class="group-editor" data-group-editor>
                    {{-- Before the rows, so that with no rows the group is sent as empty. --}}
                    <input type="hidden" name="{{ $name }}" value="">
                    <table class="table group-table">
                        <thead>
                            <tr>
                                @foreach ($field->subfields as $sub)<th>{{ $sub->label }}</th>@endforeach
                                <th></th>
                            </tr>
                        </thead>
                        <tbody data-group-rows>
                            @foreach ($rows as $r => $row)
                                @include('admin.entries.group-row', ['field' => $field, 'r' => $r, 'row' => (array) $row])
                            @endforeach
                        </tbody>
                    </table>
                    <template data-group-template>@include('admin.entries.group-row', ['field' => $field, 'r' => '__ROW__', 'row' => []])</template>
                    <button type="button" class="btn btn-secondary btn-small" data-group-add>+ {{ __('admin.content.add_row') }}</button>
                </div>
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
    @if ($fieldError = $errors->first('fields.'.$field->key) ?: $errors->first('fields.'.$field->key.'.*'))
        <div class="error">{{ $fieldError }}</div>
    @else
        @if ($field->hint)<div class="hint">{{ $field->hint }}</div>@endif
        @if ($field->type === 'markdown')<div class="hint">{{ __('admin.blocks.ui.markdown_hint') }}</div>@endif
        @if ($field->type === 'tags')<div class="hint">{{ __('admin.content.tags_hint') }}</div>@endif
    @endif
</div>
