@extends('admin.layout')

@section('title', $contentType->name_plural)

@section('content')
    <div class="page-head">
        <h1>{{ $contentType->name_plural }}</h1>
        <div class="page-head-actions">
            @can('content_types.manage')
                <a class="btn btn-secondary" href="{{ route('admin.content-types.edit', $contentType) }}">{{ __('admin.content.edit_type') }}</a>
            @endcan
            <a class="btn btn-primary" href="{{ route('admin.entries.create', array_filter([$contentType, 'locale' => $locale])) }}">{{ __('admin.content.new_entry', ['name' => mb_strtolower($contentType->name)]) }}</a>
        </div>
    </div>

    @include('admin.languages.tabs', ['route' => 'admin.entries.index', 'params' => array_filter([$contentType, 'filter' => $filter])])

    <nav class="tabs" aria-label="{{ __('admin.pages.filter') }}">
        @foreach (['' => null, 'mine' => null, 'review' => $review, 'drafts' => null] as $key => $count)
            <a href="{{ route('admin.entries.index', array_filter([$contentType, 'filter' => $key, 'locale' => $locale])) }}" @class(['active' => $filter === $key])>
                {{ $key === 'mine' ? __('admin.content.mine') : __('admin.pages.filters.'.($key ?: 'all')) }}@if ($count !== null) <span @class(['count', 'count-attention' => $count > 0])>{{ $count }}</span>@endif
            </a>
        @endforeach
    </nav>

    <div class="card card-flush">
        @if ($entries->isEmpty())
            <p class="empty">{{ __('admin.content.no_entries') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('admin.pages.title') }}</th>
                        @php($listed = array_slice(array_filter($contentType->fieldList(), fn ($f) => in_array($f->type, ['date', 'datetime', 'number', 'select', 'text'], true)), 0, 2))
                        @foreach ($listed as $field)
                            <th>{{ $field->label }}</th>
                        @endforeach
                        <th>{{ __('admin.pages.status') }}</th>
                        <th>{{ __('admin.pages.author') }}</th>
                        @foreach ($languages as $code => $language)
                            @if ($code !== $locale)<th title="{{ $language->name }}">{{ strtoupper($code) }}</th>@endif
                        @endforeach
                        <th>{{ __('admin.pages.updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        @php($entry->setRelation('contentType', $contentType))
                        <tr>
                            <td>
                                @can('update', $entry)
                                    <a href="{{ route('admin.entries.edit', [$contentType, $entry]) }}"><strong>{{ $entry->title }}</strong></a>
                                @else
                                    <strong>{{ $entry->title }}</strong>
                                @endcan
                                @if ($locale && $entry->isOutdated(collect($translations[$entry->translation_group] ?? [])->firstWhere('id', $entry->translated_from_id)))<span class="badge badge-warn" title="{{ __('admin.languages.outdated_hint') }}">{{ __('admin.languages.outdated') }}</span>@endif
                                @if (isset($proposed[$entry->id]))<span class="badge badge-info">{{ __('admin.ai.proposal_badge') }}</span>@endif
                                <div class="muted mono small">{{ $entry->path() }}</div>
                            </td>
                            @foreach ($listed as $field)
                                <td class="muted">{{ $field->display($entry->field($field->key)) }}</td>
                            @endforeach
                            <td>
                                <span @class(['badge', 'badge-ok' => $entry->isPublished(), 'badge-info' => $entry->displayStatus() === 'review', 'badge-warn' => ! $entry->isPublished() && $entry->displayStatus() !== 'review'])>
                                    {{ __('admin.pages.statuses.'.$entry->displayStatus()) }}
                                </span>
                            </td>
                            <td class="muted">{{ $entry->author?->name ?? '–' }}</td>
                            @foreach ($languages as $code => $language)
                                @if ($code !== $locale)
                                    @include('admin.languages.cell', [
                                        'translation' => $translations[$entry->translation_group][$code] ?? null,
                                        'group' => $translations[$entry->translation_group] ?? [],
                                        'editUrl' => fn ($t) => route('admin.entries.edit', [$contentType, $t]),
                                        'translateUrl' => route('admin.entries.translate', [$contentType, $entry]),
                                    ])
                                @endif
                            @endforeach
                            <td class="muted">{{ $entry->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $entries->links('pagination::simple-bootstrap-5') }}
@endsection
