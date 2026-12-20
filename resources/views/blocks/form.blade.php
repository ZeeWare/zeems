{{--
    A form. Works without JavaScript: the browser posts it, and ZeeMS sends the
    visitor back to the page at #zeems-form-<handle>-sent, which shows the
    thank-you text (see form-script).
--}}
<div class="zeems-form" id="{{ $id }}">
    @if ($heading !== '')
        <h2>{{ $heading }}</h2>
    @endif
    <p class="zeems-form-sent" id="{{ $id }}-sent" role="status" tabindex="-1" hidden>{{ $success }}</p>
    <form method="post" action="{{ $action }}" accept-charset="UTF-8"@if ($zeems) data-zeems-form="{{ $form->handle }}"@endif>
        @foreach ($fields as $field)
            @php($fid = $id.'-'.$field->key)
            <div class="zeems-field zeems-field-{{ $field->type }}">
                @if (in_array($field->type, ['radio', 'checkboxes'], true))
                    <fieldset @if ($field->hint) aria-describedby="{{ $fid }}-hint" @endif>
                        <legend>{{ $field->label }}@if ($field->required)<span class="zeems-required" aria-hidden="true"> *</span>@endif</legend>
                        @foreach ($field->options as $value => $optionLabel)
                            <label class="zeems-choice">
                                <input type="{{ $field->type === 'radio' ? 'radio' : 'checkbox' }}" name="{{ $field->key }}{{ $field->type === 'checkboxes' ? '[]' : '' }}" value="{{ $value }}"@if ($field->required && $field->type === 'radio') required @endif>
                                {{ $optionLabel }}
                            </label>
                        @endforeach
                    </fieldset>
                @elseif ($field->type === 'checkbox')
                    <label class="zeems-choice">
                        <input type="checkbox" id="{{ $fid }}" name="{{ $field->key }}" value="1"@if ($field->required) required @endif @if ($field->hint) aria-describedby="{{ $fid }}-hint" @endif>
                        {{ $field->label }}@if ($field->required)<span class="zeems-required" aria-hidden="true"> *</span>@endif
                    </label>
                @else
                    <label for="{{ $fid }}">{{ $field->label }}@if ($field->required)<span class="zeems-required" aria-hidden="true"> *</span>@endif</label>
                    @if ($field->type === 'textarea')
                        <textarea id="{{ $fid }}" name="{{ $field->key }}" rows="5" maxlength="{{ \App\Forms\FormField::MAX_TEXTAREA }}"@if ($field->placeholder !== '') placeholder="{{ $field->placeholder }}"@endif @if ($field->required) required @endif @if ($field->hint) aria-describedby="{{ $fid }}-hint" @endif></textarea>
                    @elseif ($field->type === 'select')
                        <select id="{{ $fid }}" name="{{ $field->key }}"@if ($field->required) required @endif @if ($field->hint) aria-describedby="{{ $fid }}-hint" @endif>
                            <option value="">{{ $field->placeholder !== '' ? $field->placeholder : __('front.forms.choose') }}</option>
                            @foreach ($field->options as $value => $optionLabel)
                                <option value="{{ $value }}">{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    @else
                        <input type="{{ $field->inputType() }}" id="{{ $fid }}" name="{{ $field->key }}" maxlength="{{ \App\Forms\FormField::MAX_TEXT }}"@if ($field->type === 'number') step="any"@endif @if ($field->autocomplete()) autocomplete="{{ $field->autocomplete() }}"@endif @if ($field->placeholder !== '') placeholder="{{ $field->placeholder }}"@endif @if ($field->required) required @endif @if ($field->hint) aria-describedby="{{ $fid }}-hint" @endif>
                    @endif
                @endif
                @if ($field->hint)
                    <p class="zeems-field-hint" id="{{ $fid }}-hint">{{ $field->hint }}</p>
                @endif
                <p class="zeems-field-error" id="{{ $fid }}-error" data-zeems-error="{{ $field->key }}" hidden></p>
            </div>
        @endforeach
        @if ($zeems)
            <div class="zeems-form-hp" aria-hidden="true">
                <label>{{ __('front.forms.honeypot') }} <input type="text" name="{{ $honeypot }}" tabindex="-1" autocomplete="off"></label>
            </div>
            @foreach ($hidden as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <p class="zeems-form-error" role="alert" hidden></p>
        @endif
        <p class="zeems-button-row">
            <button class="button" type="submit">{{ $submit }}</button>
        </p>
    </form>
</div>
