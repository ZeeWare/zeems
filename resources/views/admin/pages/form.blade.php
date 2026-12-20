@extends('admin.layout')

@section('title', $page->exists ? $page->title : __('admin.pages.new'))

@section('content')
    <div class="page-head">
        <h1>{{ $page->exists ? $page->title : __('admin.pages.new') }}</h1>
        @if ($page->exists)
            <a class="btn btn-secondary" href="{{ $page->url() }}" target="_blank" rel="noopener">{{ __('admin.pages.view') }}</a>
        @endif
    </div>

    @include('admin.languages.bar', ['translateUrl' => $translateUrl, 'subject' => $page, 'upToDateUrl' => $upToDateUrl])

    @include('admin.proposals', ['subject' => $page])

    <form method="post" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}" id="page-form">
        @csrf
        @if ($page->exists) @method('put') @endif
        <input type="hidden" name="locale" value="{{ $page->locale }}">

        <div class="editor">
            {{-- Texts in Arabic, Hebrew … are written from right to left. --}}
            <div class="editor-main" lang="{{ $page->locale }}"@if ($page->language()->direction() === 'rtl') dir="rtl"@endif>
                <section class="card">
                    @include('install.partials.input', ['name' => 'title', 'label' => __('admin.pages.title'), 'value' => $page->title, 'required' => true])

                    <div class="field">
                        <label for="slug">{{ __('admin.pages.address') }}</label>
                        <div class="input-prefix">
                            <span>{{ rtrim($page->language()->url('/'), '/') }}/</span>
                            <input id="slug" name="slug" type="text" value="{{ old('slug', $page->slug) }}" placeholder="{{ __('admin.pages.slug_auto') }}" @error('slug') aria-invalid="true" @enderror>
                        </div>
                        @error('slug')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.pages.slug_hint') }}</div>@enderror
                    </div>

                </section>

                @include('admin.pages.blocks')

                <section class="card">
                    <h2>{{ __('admin.pages.seo_heading') }}</h2>

                    <div class="serp" aria-label="{{ __('admin.pages.serp_preview') }}">
                        <div class="serp-url">{{ parse_url(url('/'), PHP_URL_HOST) }} › @if ($page->language()->hasPrefix){{ $page->language()->prefix }} › @endif<span data-serp-path>{{ $page->slug }}</span></div>
                        <div class="serp-title" data-serp-title></div>
                        <div class="serp-desc" data-serp-desc></div>
                    </div>

                    <div class="field">
                        <label for="meta_title">{{ __('admin.pages.meta_title') }} <span class="counter" data-count-for="meta_title" data-max="60"></span></label>
                        <input id="meta_title" name="meta_title" type="text" value="{{ old('meta_title', $page->meta_title) }}" placeholder="{{ __('admin.pages.meta_title_placeholder') }}">
                        @error('meta_title')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="meta_description">{{ __('admin.pages.meta_description') }} <span class="counter" data-count-for="meta_description" data-max="155"></span></label>
                        <textarea id="meta_description" name="meta_description" rows="3">{{ old('meta_description', $page->meta_description) }}</textarea>
                        @error('meta_description')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.pages.meta_description_hint') }}</div>@enderror
                    </div>
                    <div class="row">
                        @include('install.partials.input', ['name' => 'canonical_url', 'type' => 'url', 'label' => __('admin.pages.canonical'), 'value' => $page->canonical_url, 'hint' => __('admin.pages.canonical_hint')])
                        <div>
                            @include('install.partials.input', ['name' => 'og_image', 'type' => 'url', 'label' => __('admin.pages.og_image'), 'value' => $page->og_image, 'hint' => __('admin.pages.og_image_hint')])
                            <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#og_image">{{ __('admin.media.choose') }}</button>
                        </div>
                    </div>
                    <label class="checkbox">
                        <input type="hidden" name="noindex" value="0">
                        <input type="checkbox" name="noindex" value="1" @checked(old('noindex', $page->noindex))>
                        {{ __('admin.pages.noindex') }}
                    </label>
                </section>
            </div>

            <aside class="editor-side">
                <section class="card">
                    <h2>{{ __('admin.pages.publishing') }}</h2>
                    <div class="field">
                        <label for="status">{{ __('admin.pages.status') }}</label>
                        <select id="status" name="status">
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(old('status', $page->status) === $status)>{{ __('admin.pages.statuses.'.$status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @can('pages.publish')
                        <div class="field">
                            <label for="published_at">{{ __('admin.pages.published_at') }}</label>
                            <input id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $page->published_at?->format('Y-m-d\TH:i')) }}">
                            <div class="hint">{{ __('admin.pages.published_at_hint') }}</div>
                        </div>
                        <label class="checkbox">
                            <input type="hidden" name="is_home" value="0">
                            <input type="checkbox" name="is_home" value="1" @checked(old('is_home', $page->is_home))>
                            {{ __('admin.pages.is_home') }}
                        </label>
                        @if ($page->status === 'review')
                            <p class="hint review-note">{{ __('admin.pages.review_note', ['name' => $page->author?->name ?? '–']) }}</p>
                        @endif
                    @else
                        <p class="hint">{{ __('admin.pages.review_hint') }}</p>
                    @endcan
                    <div class="actions">
                        <span></span>
                        <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
                    </div>
                </section>
                @include('admin.analytics.search-card', ['subject' => $page])
            </aside>
        </div>
    </form>

    @if ($page->exists && auth()->user()->can('delete', $page))
        <form method="post" action="{{ route('admin.pages.destroy', $page) }}" onsubmit="return confirm(@js(__('admin.pages.confirm_delete')))" class="danger-zone">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('admin.pages.delete') }}</button>
        </form>
    @endif

    @include('admin.media.picker')

    <script>
        (function () {
            const form = document.getElementById('page-form');
            const $ = (n) => form.querySelector('[name=' + n + ']:not([type=hidden])');
            const site = @js(\App\Languages\Languages::setting('site.name', config('app.name'), $page->locale));
            const fallbackDesc = () => window.zeemsBlocksText ? window.zeemsBlocksText() : '';

            function slugify(s) {
                return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
            }

            function update() {
                const title = $('meta_title').value || (($('title').value || '…') + ' – ' + site);
                const desc = $('meta_description').value || fallbackDesc();
                form.querySelector('[data-serp-title]').textContent = title.length > 60 ? title.slice(0, 59) + '…' : title;
                form.querySelector('[data-serp-desc]').textContent = desc.length > 158 ? desc.slice(0, 157) + '…' : desc;
                form.querySelector('[data-serp-path]').textContent = $('slug').value || slugify($('title').value);
                form.querySelectorAll('[data-count-for]').forEach(function (el) {
                    const len = $(el.dataset.countFor).value.length;
                    el.textContent = len + ' / ' + el.dataset.max;
                    el.classList.toggle('over', len > Number(el.dataset.max));
                });
            }

            form.addEventListener('input', update);
            update();
        })();
    </script>
@endsection
