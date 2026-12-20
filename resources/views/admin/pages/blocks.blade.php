{{--
    The block editor. public/zeems/blocks.js builds the editor from the block
    types' fields, and writes the blocks as JSON to the hidden "blocks" input
    when the form is sent.
--}}
<section class="card blocks-card" data-blocks-editor>
    <div class="blocks-head">
        <h2>{{ __('admin.pages.content') }}</h2>
        <div class="blocks-tabs" role="tablist">
            <button type="button" role="tab" aria-selected="true" data-blocks-tab="edit">{{ __('admin.blocks.edit') }}</button>
            <button type="button" role="tab" aria-selected="false" data-blocks-tab="preview">{{ __('admin.blocks.preview') }}</button>
        </div>
    </div>

    @error('blocks')
        <div class="alert alert-error" role="alert">
            @foreach ($errors->get('blocks') as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    @enderror

    <div data-blocks-pane="edit">
        <div class="blocks" data-blocks-list></div>
        <div class="blocks-end" data-blocks-end></div>
    </div>

    <div class="blocks-preview" data-blocks-pane="preview" hidden>
        <div class="blocks-devices">
            <button type="button" class="btn btn-secondary btn-small" aria-pressed="true" data-device="desktop">{{ __('admin.blocks.desktop') }}</button>
            <button type="button" class="btn btn-secondary btn-small" aria-pressed="false" data-device="mobile">{{ __('admin.blocks.mobile') }}</button>
            <span class="muted small">{{ __('admin.blocks.preview_hint') }}</span>
        </div>
        <div class="blocks-frame" data-device-frame>
            <iframe name="zeems-preview" title="{{ __('admin.blocks.preview') }}"></iframe>
        </div>
    </div>

    <input type="hidden" name="blocks" data-blocks-input>
    <button type="submit" hidden formaction="{{ $previewUrl ?? route('admin.pages.preview') }}" formtarget="zeems-preview" formnovalidate data-blocks-preview-submit></button>
</section>

<script>
    window.ZeemsBlocks = {
        types: @json($blockTypes),
        blocks: @json($blocks),
        libraryAlt: @json((object) $libraryAlt->all()),
        baseUrl: @json(rtrim(url('/'), '/')),
        mediaPrefix: @json('/'.config('zeems.media.url_prefix').'/'),
        i18n: @json(trans('admin.blocks.ui')),
    };
</script>
<script src="{{ asset('zeems/blocks.js') }}?v={{ rawurlencode(config('zeems.version')) }}"></script>
