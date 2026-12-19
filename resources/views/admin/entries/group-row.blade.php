{{-- One row of a repeatable group in the entry editor. --}}
<tr data-group-row>
    @foreach ($field->subfields as $sub)
        @php($subName = 'fields['.$field->key.']['.$r.']['.$sub->key.']')
        @php($subId = 'field-'.$field->key.'-'.$r.'-'.$sub->key)
        @php($subValue = $row[$sub->key] ?? null)
        <td>
            @switch($sub->type)
                @case('textarea')
                @case('markdown')
                    <textarea id="{{ $subId }}" name="{{ $subName }}" rows="2" aria-label="{{ $sub->label }}">{{ $subValue }}</textarea>
                    @break
                @case('checkbox')
                    <input type="hidden" name="{{ $subName }}" value="0">
                    <input type="checkbox" id="{{ $subId }}" name="{{ $subName }}" value="1" aria-label="{{ $sub->label }}" @checked($subValue)>
                    @break
                @case('image')
                    <input id="{{ $subId }}" name="{{ $subName }}" type="text" value="{{ $subValue }}" placeholder="/media/…" aria-label="{{ $sub->label }}">
                    <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#{{ $subId }}">{{ __('admin.media.choose') }}</button>
                    @break
                @default
                    <input id="{{ $subId }}" name="{{ $subName }}" aria-label="{{ $sub->label }}" value="{{ $subValue }}"
                        type="{{ ['number' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'email' => 'email'][$sub->type] ?? 'text' }}"
                        @if ($sub->type === 'number') step="any" @endif>
            @endswitch
        </td>
    @endforeach
    <td class="group-row-tools">
        <button type="button" class="btn btn-secondary btn-small" data-group-up title="{{ __('admin.blocks.ui.move_up') }}">↑</button>
        <button type="button" class="btn btn-secondary btn-small" data-group-down title="{{ __('admin.blocks.ui.move_down') }}">↓</button>
        <button type="button" class="btn btn-danger btn-small" data-group-remove title="{{ __('admin.blocks.ui.remove') }}">×</button>
    </td>
</tr>
