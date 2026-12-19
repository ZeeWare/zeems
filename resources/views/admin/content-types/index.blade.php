@extends('admin.layout')

@section('title', __('admin.content.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.content.heading') }}</h1>
        <a class="btn btn-primary" href="{{ route('admin.content-types.create') }}">{{ __('admin.content.new') }}</a>
    </div>

    @if (session('import_errors'))
        <div class="alert alert-warning" role="alert">
            <strong>{{ __('admin.content.import.errors_heading') }}</strong>
            <ul>@foreach (session('import_errors') as $importError)<li>{{ $importError }}</li>@endforeach</ul>
        </div>
    @endif
    @error('file')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror
    @foreach ($problems as $problem)
        <div class="alert alert-warning" role="alert">{{ $problem }}</div>
    @endforeach
    @error('type')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    <p class="hint">{{ __('admin.content.intro') }}</p>

    @if ($types->isNotEmpty())
        <div class="card card-flush">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('admin.content.name_plural') }}</th>
                        <th>{{ __('admin.pages.address') }}</th>
                        <th>{{ __('admin.content.fields') }}</th>
                        <th class="num">{{ __('admin.content.entries') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($types as $type)
                        <tr>
                            <td>
                                <a href="{{ route('admin.entries.index', $type) }}"><strong>{{ $type->name_plural }}</strong></a>
                                @if ($type->isLocked())<span class="pill">{{ \App\Content\CodeTypes::describe($type->source) }}</span>@endif
                            </td>
                            <td class="muted mono">/{{ $type->prefix }}</td>
                            <td class="muted small">{{ implode(', ', array_map(fn ($f) => $f->label, $type->fieldList())) ?: '–' }}</td>
                            <td class="num">{{ $type->entries_count }}</td>
                            <td class="num"><a href="{{ route('admin.content-types.edit', $type) }}">{{ __('admin.content.edit') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="grid-2 grid-even grid-gap">
        <section class="card">
            <h2>{{ __('admin.content.export.heading') }}</h2>
            @if ($types->isEmpty())
                <p class="muted">{{ __('admin.content.export.nothing') }}</p>
            @else
                <form method="get" action="{{ route('admin.content-types.export') }}">
                    @foreach ($types as $type)
                        <label class="checkbox"><input type="checkbox" name="types[]" value="{{ $type->handle }}" checked> {{ $type->name_plural }} <span class="muted small">({{ $type->entries_count }})</span></label>
                    @endforeach
                    <label class="checkbox"><input type="hidden" name="entries" value="0"><input type="checkbox" name="entries" value="1" checked> {{ __('admin.content.export.with_entries') }}</label>
                    <p class="hint">{{ __('admin.content.export.hint') }}</p>
                    <button class="btn btn-secondary" type="submit">{{ __('admin.content.export.download') }}</button>
                </form>
            @endif
        </section>
        <section class="card">
            <h2>{{ __('admin.content.import.heading') }}</h2>
            <form method="post" action="{{ route('admin.content-types.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="field"><input type="file" name="file" accept=".json,application/json" required></div>
                <label class="checkbox"><input type="checkbox" name="update_types" value="1"> {{ __('admin.content.import.update_types') }}</label>
                <label class="checkbox"><input type="checkbox" name="update_entries" value="1"> {{ __('admin.content.import.update_entries') }}</label>
                <p class="hint">{{ __('admin.content.import.hint') }}</p>
                <button class="btn btn-secondary" type="submit">{{ __('admin.content.import.submit') }}</button>
            </form>
        </section>
    </div>

    <section class="card grid-gap">
        <h2>{{ __('admin.content.presets_heading') }}</h2>
        <p class="hint">{{ __('admin.content.presets_hint') }}</p>
        <div class="preset-list">
            @foreach ($presets as $key => $preset)
                <a class="preset" href="{{ route('admin.content-types.create', ['preset' => $key]) }}">
                    <strong>{{ $preset['name_plural'] }}</strong>
                    <span class="muted small">{{ implode(', ', array_column($preset['fields'], 'label')) }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endsection
