{{-- One field in the field builder. $i is its index in the form. --}}
@php($existing = filled($field['key'] ?? null) && $i !== '__INDEX__')
<div class="field-row" data-field-row>
    <div class="field-row-main">
        <div class="field">
            <label>{{ __('admin.content.field_label') }}</label>
            <input type="text" name="fields[{{ $i }}][label]" value="{{ $field['label'] ?? '' }}" data-field-label required>
            @error("fields.$i.label")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label>{{ __('admin.content.field_key') }}</label>
            <input type="text" name="fields[{{ $i }}][key]" value="{{ $field['key'] ?? '' }}" class="mono" data-field-key pattern="[a-z][a-z0-9_]*" required @if ($existing) data-touched="1" @endif>
            @error("fields.$i.key")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label>{{ __('admin.content.field_type') }}</label>
            <select name="fields[{{ $i }}][type]" data-field-type>
                @foreach (\App\Content\Field::TYPES as $fieldType)
                    <option value="{{ $fieldType }}" @selected(($field['type'] ?? 'text') === $fieldType)>{{ __('admin.content.types.'.$fieldType) }}</option>
                @endforeach
            </select>
        </div>
        <div class="field-row-tools">
            <button type="button" class="btn btn-secondary btn-small" data-field-up title="{{ __('admin.blocks.ui.move_up') }}">↑</button>
            <button type="button" class="btn btn-secondary btn-small" data-field-down title="{{ __('admin.blocks.ui.move_down') }}">↓</button>
            <button type="button" class="btn btn-danger btn-small" data-field-remove>{{ __('admin.delete') }}</button>
        </div>
    </div>
    <div class="field-row-extra">
        <label class="checkbox">
            <input type="hidden" name="fields[{{ $i }}][required]" value="0">
            <input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked($field['required'] ?? false)>
            {{ __('admin.content.field_required') }}
        </label>
        @if (\App\Languages\Languages::isMultilingual())
            <label class="checkbox" title="{{ __('admin.content.field_shared_hint') }}">
                <input type="hidden" name="fields[{{ $i }}][shared]" value="0">
                <input type="checkbox" name="fields[{{ $i }}][shared]" value="1" @checked($field['shared'] ?? false)>
                {{ __('admin.content.field_shared') }}
            </label>
        @endif
        <div class="field">
            <label>{{ __('admin.content.field_hint') }}</label>
            <input type="text" name="fields[{{ $i }}][hint]" value="{{ $field['hint'] ?? '' }}">
        </div>
        <div class="field">
            <label>{{ __('admin.content.field_schema') }}</label>
            <input type="text" name="fields[{{ $i }}][schema]" value="{{ $field['schema'] ?? '' }}" class="mono" placeholder="startDate">
            @error("fields.$i.schema")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field" data-field-show="entry">
            <label>{{ __('admin.content.field_target') }}</label>
            <select name="fields[{{ $i }}][target]">
                <option value="">–</option>
                @foreach (\App\Models\ContentType::cached() as $targetType)
                    <option value="{{ $targetType->handle }}" @selected(($field['target'] ?? null) === $targetType->handle)>{{ $targetType->name_plural }}</option>
                @endforeach
            </select>
            @error("fields.$i.target")<div class="error">{{ $message }}</div>@enderror
        </div>
        <label class="checkbox" data-field-show="entry">
            <input type="hidden" name="fields[{{ $i }}][multiple]" value="0">
            <input type="checkbox" name="fields[{{ $i }}][multiple]" value="1" @checked($field['multiple'] ?? false)>
            {{ __('admin.content.field_multiple') }}
        </label>
        <label class="checkbox" data-field-show="select tags">
            <input type="hidden" name="fields[{{ $i }}][terms]" value="0">
            <input type="checkbox" name="fields[{{ $i }}][terms]" value="1" @checked(filled($field['segment'] ?? null) || filter_var($field['terms'] ?? false, FILTER_VALIDATE_BOOL))>
            {{ __('admin.content.field_terms') }}
        </label>
        <div class="field" data-field-show="select tags">
            <label>{{ __('admin.content.field_segment') }}</label>
            <input type="text" name="fields[{{ $i }}][segment]" value="{{ $field['segment'] ?? '' }}" class="mono" placeholder="{{ __('admin.content.field_segment_placeholder') }}">
            @error("fields.$i.segment")<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.content.field_segment_hint') }}</div>@enderror
        </div>
        <div class="field field-wide" data-field-show="group">
            <label>{{ __('admin.content.field_subfields') }}</label>
            <textarea name="fields[{{ $i }}][fields]" rows="4" class="mono" placeholder="time | {{ __('admin.content.example_time') }} | datetime | startDate&#10;title | {{ __('admin.content.example_title') }} | text | name">{{ is_array($field['fields'] ?? null) ? \App\Content\ContentTypeInput::subfieldsText($field['fields']) : ($field['fields'] ?? '') }}</textarea>
            @error("fields.$i.fields")<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.content.field_subfields_hint', ['types' => implode(', ', \App\Content\Field::SUBFIELD_TYPES)]) }}</div>@enderror
        </div>
        <div class="field" data-field-options>
            <label>{{ __('admin.content.field_options') }}</label>
            <textarea name="fields[{{ $i }}][options]" rows="3" placeholder="in_stock|{{ __('admin.content.presets.product.in_stock') }}">{{ is_array($field['options'] ?? null) ? \App\Content\ContentTypeInput::optionsText($field['options']) : ($field['options'] ?? '') }}</textarea>
            @error("fields.$i.options")<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.content.field_options_hint') }}</div>@enderror
        </div>
    </div>
</div>
