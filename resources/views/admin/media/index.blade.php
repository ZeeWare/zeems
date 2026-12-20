@extends('admin.layout')

@section('title', __('admin.media.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.media.heading') }}</h1>
    </div>

    @error('files')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror
    @error('files.*')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror

    <form method="post" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="dropzone" data-dropzone>
        @csrf
        <input type="file" name="files[]" id="files" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" required>
        <label for="files">
            <strong>{{ __('admin.media.drop') }}</strong>
            <span class="hint">{{ __('admin.media.types', ['max' => $maxKb >= 1024 ? round($maxKb / 1024).' MB' : $maxKb.' KB']) }}</span>
        </label>
        <button class="btn btn-primary" type="submit">{{ __('admin.media.upload') }}</button>
    </form>

    <div class="alert alert-info" role="status" hidden data-upload-status></div>
    <div class="alert alert-error" role="alert" hidden data-upload-errors></div>

    <div data-media-list>
    <nav class="tabs">
        @foreach (['' => __('admin.media.all'), 'images' => __('admin.media.images'), 'missing-alt' => __('admin.media.missing_alt').' ('.$missingAlt.')'] as $filter => $label)
            <a href="{{ route('admin.media.index', array_filter(['filter' => $filter])) }}" @class(['active' => request('filter', '') === $filter])>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($items->isEmpty())
        <div class="card"><p class="muted" style="margin:0">{{ __('admin.media.empty') }}</p></div>
    @else
        <ul class="media-grid">
            @foreach ($items as $item)
                <li>
                    <a @can('update', $item) href="{{ route('admin.media.edit', $item) }}" @else href="{{ $item->url() }}" target="_blank" rel="noopener" @endcan>
                        @if ($item->isImage())
                            <img src="{{ $item->thumbnailUrl() }}" alt="{{ $item->alt }}" loading="lazy">
                        @else
                            <span class="file-icon">PDF</span>
                        @endif
                        <span class="media-name">{{ $item->original_name }}</span>
                        @if ($item->isImage() && ! $item->alt)
                            <span class="badge badge-warn">{{ __('admin.media.no_alt') }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $items->links('pagination::simple-bootstrap-5') }}
    @endif
    </div>

    @include('admin.media.uploader')

    <script>
        (function () {
            const zone = document.querySelector('[data-dropzone]');
            const input = zone.querySelector('input[type=file]');
            ['dragenter', 'dragover'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.add('over'); }));
            ['dragleave', 'drop'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.remove('over'); }));
            const status = document.querySelector('[data-upload-status]');
            const errorBox = document.querySelector('[data-upload-errors]');
            const busy = @js(__('admin.media.uploading'));
            const done = @js([trans_choice('admin.media.uploaded', 0), trans_choice('admin.media.uploaded', 1), trans_choice('admin.media.uploaded', 2, ['count' => '#'])]);
            let running = false;

            // Each file is its own request, so many files at once stay under the server's size limit.
            async function upload(files) {
                if (running || !files.length) return;
                running = true;
                zone.classList.add('busy');
                errorBox.hidden = true;
                status.className = 'alert alert-info';
                status.hidden = false;
                const result = await window.zeemsUploadMedia(files, (i, total) => {
                    status.textContent = busy.replace(':done', Math.min(i + 1, total)).replace(':total', total);
                });
                const n = result.items.length;
                status.textContent = n === 0 ? done[0] : n === 1 ? done[1] : done[2].replace('#', n);
                status.className = 'alert alert-success';
                status.hidden = n === 0 && result.errors.length > 0;
                if (result.errors.length) {
                    errorBox.replaceChildren(...result.errors.map(t => { const p = document.createElement('div'); p.textContent = t; return p; }));
                    errorBox.hidden = false;
                }
                if (n) {
                    const html = await fetch(location.href).then(r => r.text()).catch(() => null);
                    const fresh = html && new DOMParser().parseFromString(html, 'text/html').querySelector('[data-media-list]');
                    if (fresh) document.querySelector('[data-media-list]').replaceWith(fresh);
                }
                input.value = '';
                zone.classList.remove('busy');
                running = false;
            }

            zone.addEventListener('drop', ev => upload(ev.dataTransfer.files));
            input.addEventListener('change', () => upload(input.files));
            zone.addEventListener('submit', ev => { ev.preventDefault(); upload(input.files); });
        })();
    </script>
@endsection
