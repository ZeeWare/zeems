{{-- One field in the form builder. $i is its index in the form. --}}
<div class="field-row" data-field-row>
    <div class="field-row-main">
        <div class="field">
            <label>{{ __('forms.field_label') }}</label>
            <input type="text" name="fields[{{ $i }}][label]" value="{{ $field['label'] ?? '' }}" data-field-label required maxlength="200">
            @error("fields.$i.label")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label>{{ __('forms.field_key') }}</label>
            <input type="text" name="fields[{{ $i }}][key]" value="{{ $field['key'] ?? '' }}" class="mono" data-field-key pattern="[a-z][a-z0-9_]*" required @if (filled($field['key'] ?? null) && $i !== '__INDEX__') data-touched="1" @endif>
            @error("fields.$i.key")<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label>{{ __('forms.field_type') }}</label>
            <select name="fields[{{ $i }}][type]" data-field-type>
                @foreach (\App\Forms\FormField::TYPES as $fieldType)
                    <option value="{{ $fieldType }}" @selected(($field['type'] ?? 'text') === $fieldType)>{{ __('forms.types.'.$fieldType) }}</option>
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
            <input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked(filter_var($field['required'] ?? false, FILTER_VALIDATE_BOOL))>
            {{ __('forms.field_required') }}
        </label>
        <div class="field" data-field-hide="checkbox radio checkboxes">
            <label>{{ __('forms.field_placeholder') }}</label>
            <input type="text" name="fields[{{ $i }}][placeholder]" value="{{ $field['placeholder'] ?? '' }}" maxlength="200">
        </div>
        <div class="field">
            <label>{{ __('forms.field_hint') }}</label>
            <input type="text" name="fields[{{ $i }}][hint]" value="{{ $field['hint'] ?? '' }}" maxlength="500">
        </div>
        <div class="field field-wide" data-field-show="select radio checkboxes">
            <label>{{ __('forms.field_options') }}</label>
            <textarea name="fields[{{ $i }}][options]" rows="3" placeholder="{{ __('forms.field_options_placeholder') }}">{{ is_array($field['options'] ?? null) ? \App\Forms\FormInput::optionsText($field['options']) : ($field['options'] ?? '') }}</textarea>
            @error("fields.$i.options")<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('forms.field_options_hint') }}</div>@enderror
        </div>
    </div>
</div>
