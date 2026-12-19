@extends('admin.layout')

@section('title', __('admin.languages.xliff.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.languages.xliff.heading') }}</h1>
        <a class="btn btn-secondary" href="{{ route('admin.pages.index') }}">{{ __('admin.nav.pages') }}</a>
    </div>
    <p class="muted">{{ __('admin.languages.xliff.intro', ['language' => $main->name]) }}</p>

    @if (session('xliff_errors'))
        <div class="alert alert-warning" role="alert">
            @foreach (session('xliff_errors') as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <section class="card">
        <h2>{{ __('admin.languages.xliff.export') }}</h2>
        @if ($targets === [])
            <p class="empty">{{ __('admin.languages.xliff.no_targets') }}</p>
        @else
            <form method="get" action="{{ route('admin.translations.export') }}" class="inline-form">
                <div class="field">
                    <label for="xliff-locale">{{ __('admin.languages.xliff.target') }}</label>
                    <select id="xliff-locale" name="locale">
                        @foreach ($targets as $code => $language)
                            <option value="{{ $code }}">{{ $language->name }} ({{ trans_choice('admin.languages.xliff.todo', $counts[$code], ['count' => $counts[$code]]) }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="xliff-scope">{{ __('admin.languages.xliff.scope') }}</label>
                    <select id="xliff-scope" name="scope">
                        <option value="todo">{{ __('admin.languages.xliff.scope_todo') }}</option>
                        <option value="all">{{ __('admin.languages.xliff.scope_all') }}</option>
                    </select>
                </div>
                <div class="field">
                    <label>&nbsp;</label>
                    <button class="btn btn-primary" type="submit">{{ __('admin.languages.xliff.download') }}</button>
                </div>
            </form>
            <p class="hint">{{ __('admin.languages.xliff.export_hint') }}</p>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('admin.languages.xliff.import') }}</h2>
        <form method="post" action="{{ route('admin.translations.import') }}" enctype="multipart/form-data" class="inline-form">
            @csrf
            <div class="field">
                <label for="xliff-file">{{ __('admin.languages.xliff.file') }}</label>
                <input id="xliff-file" type="file" name="file" accept=".xlf,.xliff,.xml" required>
                @error('file')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label>&nbsp;</label>
                <button class="btn btn-primary" type="submit">{{ __('admin.languages.xliff.upload') }}</button>
            </div>
        </form>
        <p class="hint">{{ __('admin.languages.xliff.import_hint') }}</p>
    </section>
@endsection
