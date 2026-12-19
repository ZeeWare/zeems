@extends('admin.layout')

@section('title', __('admin.content.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.content.heading') }}</h1>
        <a class="btn btn-primary" href="{{ route('admin.content-types.create') }}">{{ __('admin.content.new') }}</a>
    </div>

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
