@extends('admin.layout')

@section('title', $entry->exists ? $entry->title : __('admin.content.new_entry', ['name' => mb_strtolower($contentType->name)]))

@section('content')
    <div class="page-head">
        <h1>{{ $entry->exists ? $entry->title : __('admin.content.new_entry', ['name' => mb_strtolower($contentType->name)]) }}</h1>
        <div class="page-head-actions">
            <a class="btn btn-secondary" href="{{ route('admin.entries.index', $contentType) }}">{{ __('admin.content.back', ['name' => $contentType->name_plural]) }}</a>
            @if ($entry->exists)
                <a class="btn btn-secondary" href="{{ $entry->url() }}" target="_blank" rel="noopener">{{ __('admin.pages.view') }}</a>
            @endif
        </div>
    </div>

    @include('admin.languages.bar', ['translateUrl' => $translateUrl, 'subject' => $entry, 'upToDateUrl' => $upToDateUrl])

    @include('admin.proposals', ['subject' => $entry])

    <form method="post" action="{{ $entry->exists ? route('admin.entries.update', [$contentType, $entry]) : route('admin.entries.store', $contentType) }}" id="page-form">
        @csrf
        @if ($entry->exists) @method('put') @endif
        <input type="hidden" name="locale" value="{{ $entry->locale }}">

        <div class="editor">
            {{-- Texts in Arabic, Hebrew … are written from right to left. --}}
            <div class="editor-main" lang="{{ $entry->locale }}"@if ($entry->language()->direction() === 'rtl') dir="rtl"@endif>
                <section class="card">
                    @include('install.partials.input', ['name' => 'title', 'label' => __('admin.pages.title'), 'value' => $entry->title, 'required' => true])

                    <div class="field">
                        <label for="slug">{{ __('admin.pages.address') }}</label>
                        <div class="input-prefix">
                            <span>{{ rtrim($entry->language()->url('/'), '/') }}/{{ $contentType->prefixFor($entry->language()->code) }}/</span>
                            <input id="slug" name="slug" type="text" value="{{ old('slug', $entry->slug) }}" placeholder="{{ __('admin.pages.slug_auto') }}" @error('slug') aria-invalid="true" @enderror>
                        </div>
                        @error('slug')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.pages.slug_hint') }}</div>@enderror
                    </div>

                    @php($mainEntry = $entry->exists ? \App\Content\EntryInput::mainTranslation($contentType, $entry, $entry->locale) : null)
                    @foreach ($contentType->fieldList() as $field)
                        @if ($field->shared && $mainEntry)
                            {{-- The same in every language: changed in the main language. --}}
                            <fieldset class="plain-fieldset shared-field" disabled>
                                @include('admin.entries.field', ['field' => $field, 'value' => $mainEntry->field($field->key)])
                                <p class="hint">{{ __('admin.content.field_shared_locked', ['language' => $mainEntry->language()->name]) }} <a href="{{ route('admin.entries.edit', [$contentType, $mainEntry]) }}">{{ __('admin.content.edit_main') }}</a></p>
                            </fieldset>
                        @else
                            @include('admin.entries.field', ['field' => $field, 'value' => $entry->field($field->key)])
                        @endif
                    @endforeach
                </section>

                @if ($contentType->hasBlocks())
                    @include('admin.pages.blocks', ['previewUrl' => route('admin.entries.preview', $contentType), 'libraryAlt' => collect()])
                @endif

                <section class="card">
                    <h2>{{ __('admin.pages.seo_heading') }}</h2>
                    <div class="serp" aria-label="{{ __('admin.pages.serp_preview') }}">
                        <div class="serp-url">{{ parse_url(url('/'), PHP_URL_HOST) }} › @if ($entry->language()->hasPrefix){{ $entry->language()->prefix }} › @endif{{ $contentType->prefixFor($entry->language()->code) }} › <span data-serp-path>{{ $entry->slug }}</span></div>
                        <div class="serp-title" data-serp-title></div>
                        <div class="serp-desc" data-serp-desc></div>
                    </div>
                    <div class="field">
                        <label for="meta_title">{{ __('admin.pages.meta_title') }} <span class="counter" data-count-for="meta_title" data-max="60"></span></label>
                        <input id="meta_title" name="meta_title" type="text" value="{{ old('meta_title', $entry->meta_title) }}" placeholder="{{ __('admin.pages.meta_title_placeholder') }}">
                        @error('meta_title')<div class="error">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="meta_description">{{ __('admin.pages.meta_description') }} <span class="counter" data-count-for="meta_description" data-max="155"></span></label>
                        <textarea id="meta_description" name="meta_description" rows="3">{{ old('meta_description', $entry->meta_description) }}</textarea>
                        @error('meta_description')<div class="error">{{ $message }}</div>@else<div class="hint">{{ __('admin.pages.meta_description_hint') }}</div>@enderror
                    </div>
                    <div class="row">
                        @include('install.partials.input', ['name' => 'canonical_url', 'type' => 'url', 'label' => __('admin.pages.canonical'), 'value' => $entry->canonical_url, 'hint' => __('admin.pages.canonical_hint')])
                        <div>
                            @include('install.partials.input', ['name' => 'og_image', 'type' => 'url', 'label' => __('admin.pages.og_image'), 'value' => $entry->og_image, 'hint' => __('admin.content.og_image_hint')])
                            <button type="button" class="btn btn-secondary btn-small" data-media-pick="url:#og_image">{{ __('admin.media.choose') }}</button>
                        </div>
                    </div>
                    <label class="checkbox">
                        <input type="hidden" name="noindex" value="0">
                        <input type="checkbox" name="noindex" value="1" @checked(old('noindex', $entry->noindex))>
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
                                <option value="{{ $status }}" @selected(old('status', $entry->status) === $status)>{{ __('admin.pages.statuses.'.$status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @can('pages.publish')
                        <div class="field">
                            <label for="published_at">{{ __('admin.pages.published_at') }}</label>
                            <input id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $entry->published_at?->format('Y-m-d\TH:i')) }}">
                            <div class="hint">{{ __('admin.pages.published_at_hint') }}</div>
                        </div>
                        @if ($entry->status === 'review')
                            <p class="hint review-note">{{ __('admin.pages.review_note', ['name' => $entry->author?->name ?? '–']) }}</p>
                        @endif
                    @else
                        <p class="hint">{{ __('admin.pages.review_hint') }}</p>
                    @endcan
                    <div class="actions">
                        <span></span>
                        <button class="btn btn-primary" type="submit">{{ __('admin.save') }}</button>
                    </div>
                </section>
                @include('admin.analytics.search-card', ['subject' => $entry])
            </aside>
        </div>
    </form>

    @if ($entry->exists && auth()->user()->can('delete', $entry))
        <form method="post" action="{{ route('admin.entries.destroy', [$contentType, $entry]) }}" onsubmit="return confirm(@js(__('admin.content.confirm_delete_entry')))" class="danger-zone">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('admin.content.delete_entry') }}</button>
        </form>
    @endif

    @include('admin.media.picker')

    <script>
        (function () {
            const form = document.getElementById('page-form');
            const $ = (n) => form.querySelector('[name=' + n + ']:not([type=hidden])');
            const site = @js(\App\Languages\Languages::setting('site.name', config('app.name'), $entry->locale));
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

            // Repeatable groups: add, move and remove rows.
            let rowCount = 0;
            form.addEventListener('click', function (e) {
                const editor = e.target.closest('[data-group-editor]');
                if (!editor) return;
                const row = e.target.closest('[data-group-row]');
                if (e.target.matches('[data-group-add]')) {
                    const html = editor.querySelector('[data-group-template]').innerHTML.replaceAll('__ROW__', 'n' + rowCount++);
                    editor.querySelector('[data-group-rows]').insertAdjacentHTML('beforeend', html);
                    editor.querySelector('[data-group-rows]').lastElementChild.querySelector('input:not([type=hidden]), textarea')?.focus();
                }
                if (e.target.matches('[data-group-remove]')) row.remove();
                if (e.target.matches('[data-group-up]') && row.previousElementSibling) row.previousElementSibling.before(row);
                if (e.target.matches('[data-group-down]') && row.nextElementSibling) row.nextElementSibling.after(row);
            });

        })();
    </script>
@endsection
