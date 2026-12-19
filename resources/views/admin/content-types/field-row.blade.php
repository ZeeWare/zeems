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
        <div class="field">
            <label>{{ __('admin.content.field_hint') }}</label>
            <input type="text" name="fields[{{ $i }}][hint]" value="{{ $field['hint'] ?? '' }}">
        </div>
        <div class="field">
            <label>{{ __('admin.content.field_schema') }}</label>
            <input type="text" name="fields[{{ $i }}][schema]" value="{{ $field['schema'] ?? '' }}" class="mono" placeholder="startDate">
            @error("fields.$i.schema")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field" data-field-options>
            <label>{{ __('admin.content.field_options') }}</label>
            <textarea name="fields[{{ $i }}][options]" rows="3" placeholder="in_stock|{{ __('admin.content.presets.product.in_stock') }}">{{ is_array($field['options'] ?? null) ? \App\Content\ContentTypeInput::optionsText($field['options']) : ($field['options'] ?? '') }}</textarea>
            @error("fields.$i.options")<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.content.field_options_hint') }}</div>@enderror
        </div>
    </div>
</div>
