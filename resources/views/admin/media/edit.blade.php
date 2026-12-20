@extends('admin.layout')

@section('title', $media->original_name)

@section('content')
    <div class="page-head">
        <h1>{{ $media->original_name }}</h1>
        <a class="btn btn-secondary" href="{{ route('admin.media.index') }}">{{ __('admin.media.back') }}</a>
    </div>

    <div class="editor">
        <div class="editor-main">
            <section class="card media-preview">
                @if ($media->isImage())
                    <img src="{{ $media->url() }}" alt="{{ $media->alt }}">
                @else
                    <a href="{{ $media->url() }}" target="_blank" rel="noopener">{{ $media->original_name }}</a>
                @endif
            </section>

            <section class="card">
                <form method="post" action="{{ route('admin.media.update', $media) }}">
                    @csrf
                    @method('put')
                    <div class="field">
                        <label for="alt">{{ __('admin.media.alt') }}</label>
                        <textarea id="alt" name="alt" rows="2">{{ old('alt', $media->alt) }}</textarea>
                        <div class="hint">{{ __('admin.media.alt_hint') }}</div>
                    </div>
                    @foreach (\App\Languages\Languages::all() as $code => $language)
                        @continue($language->isDefault)
                        <div class="field">
                            <label for="alt-{{ $code }}">{{ __('admin.media.alt') }} ({{ $language->name }})</label>
                            <textarea id="alt-{{ $code }}" name="alt_translations[{{ $code }}]" rows="2" lang="{{ $code }}" placeholder="{{ $media->alt }}">{{ old("alt_translations.$code", ((array) $media->alt_translations)[$code] ?? '') }}</textarea>
                        </div>
                    @endforeach
                    <div class="actions">
                        <span></span>
                        <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
                    </div>
                </form>
            </section>
        </div>

        <aside class="editor-side">
            <section class="card">
                <h2>{{ __('admin.media.details') }}</h2>
                <table class="summary">
                    <tr><th>{{ __('admin.media.type') }}</th><td>{{ $media->mime_type }}</td></tr>
                    <tr><th>{{ __('admin.media.size') }}</th><td>{{ $media->humanSize() }}</td></tr>
                    @if ($media->width)
                        <tr><th>{{ __('admin.media.dimensions') }}</th><td>{{ $media->width }} × {{ $media->height }}</td></tr>
                    @endif
                    @if ($media->variants)
                        <tr><th>{{ __('admin.media.variants') }}</th><td>{{ collect($media->variants)->map(fn ($v) => strtoupper($v['format']).' '.$v['width'])->implode(', ') }}</td></tr>
                    @endif
                    <tr><th>{{ __('admin.media.uploaded_at') }}</th><td>{{ $media->created_at->diffForHumans() }}</td></tr>
                </table>
                <div class="field">
                    <label for="url">URL</label>
                    <input id="url" type="text" value="{{ $media->url() }}" readonly onclick="this.select()">
                </div>
                <div class="field">
                    <label for="md">Markdown</label>
                    <input id="md" type="text" value="{{ $media->markdown() }}" readonly onclick="this.select()" class="mono">
                </div>
            </section>

            <section class="card">
                <h2>{{ __('admin.media.used_by') }}</h2>
                @forelse ($usedBy as $page)
                    <p style="margin:0 0 .25rem"><a href="{{ route('admin.pages.edit', $page) }}">{{ $page->title }}</a></p>
                @empty
                    <p class="muted" style="margin:0">{{ __('admin.media.unused') }}</p>
                @endforelse

                <form method="post" action="{{ route('admin.media.destroy', $media) }}" style="margin-top:16px"
                      onsubmit="return confirm(@js($usedBy->isEmpty() ? __('admin.media.confirm_delete') : __('admin.media.confirm_delete_used', ['count' => $usedBy->count()])))">
                    @csrf
                    @method('delete')
                    <button class="btn btn-danger" type="submit">{{ __('admin.delete') }}</button>
                </form>
            </section>
        </aside>
    </div>
@endsection
