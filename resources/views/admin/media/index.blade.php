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

    <script>
        (function () {
            const zone = document.querySelector('[data-dropzone]');
            const input = zone.querySelector('input[type=file]');
            ['dragenter', 'dragover'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.add('over'); }));
            ['dragleave', 'drop'].forEach(e => zone.addEventListener(e, ev => { ev.preventDefault(); zone.classList.remove('over'); }));
            zone.addEventListener('drop', ev => { input.files = ev.dataTransfer.files; zone.submit(); });
            input.addEventListener('change', () => input.files.length && zone.submit());
        })();
    </script>
@endsection
