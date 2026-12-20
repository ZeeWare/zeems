@extends('admin.layout')

@section('title', __('admin.pages.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.pages.heading') }}</h1>
        <div class="page-head-actions">
            @if ($locale)
                <a class="btn btn-secondary" href="{{ route('admin.translations.index') }}">{{ __('admin.languages.xliff.heading') }}</a>
            @endif
            <a class="btn btn-primary" href="{{ route('admin.pages.create', array_filter(['locale' => $locale])) }}">{{ __('admin.pages.new') }}</a>
        </div>
    </div>

    @include('admin.languages.tabs', ['route' => 'admin.pages.index', 'params' => array_filter(['filter' => $filter])])

    <nav class="tabs" aria-label="{{ __('admin.pages.filter') }}">
        @foreach ($filters as $key => $count)
            <a href="{{ route('admin.pages.index', array_filter(['filter' => $key, 'locale' => $locale])) }}" @class(['active' => $filter === $key])>
                {{ __('admin.pages.filters.'.($key ?: 'all')) }}@if ($count !== null) <span @class(['count', 'count-attention' => $key === 'review' && $count > 0])>{{ $count }}</span>@endif
            </a>
        @endforeach
    </nav>

    <div class="card card-flush">
        @if ($pages->isEmpty())
            <p class="empty">{{ __('admin.pages.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('admin.pages.title') }}</th>
                        <th>{{ __('admin.pages.address') }}</th>
                        <th>{{ __('admin.pages.status') }}</th>
                        <th>{{ __('admin.pages.author') }}</th>
                        <th>{{ __('admin.pages.seo') }}</th>
                        @foreach ($languages as $code => $language)
                            @if ($code !== $locale)<th title="{{ $language->name }}">{{ strtoupper($code) }}</th>@endif
                        @endforeach
                        <th>{{ __('admin.pages.updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pages as $page)
                        <tr>
                            <td>
                                @can('update', $page)
                                    <a href="{{ route('admin.pages.edit', $page) }}"><strong>{{ $page->title }}</strong></a>
                                @else
                                    <strong>{{ $page->title }}</strong>
                                    <a class="muted small" href="{{ $page->url() }}" target="_blank" rel="noopener">{{ __('admin.pages.view') }}</a>
                                @endcan
                                @if ($page->is_home)<span class="pill">{{ __('admin.pages.home') }}</span>@endif
                                @if ($locale && $page->isOutdated(collect($translations[$page->translation_group] ?? [])->firstWhere('id', $page->translated_from_id)))<span class="badge badge-warn" title="{{ __('admin.languages.outdated_hint') }}">{{ __('admin.languages.outdated') }}</span>@endif
                                @if (isset($proposed[$page->id]))<span class="badge badge-info">{{ __('admin.ai.proposal_badge') }}</span>@endif
                            </td>
                            <td class="muted mono">{{ $page->path() }}</td>
                            <td>
                                <span @class(['badge', 'badge-ok' => $page->isPublished(), 'badge-info' => $page->displayStatus() === 'review', 'badge-warn' => ! $page->isPublished() && $page->displayStatus() !== 'review'])>
                                    {{ __('admin.pages.statuses.'.$page->displayStatus()) }}
                                </span>
                            </td>
                            <td class="muted">{{ $page->author?->name ?? '–' }}</td>
                            <td>
                                @if ($page->noindex)
                                    <span class="badge badge-warn">noindex</span>
                                @elseif (! $page->meta_description)
                                    <span class="badge badge-warn">{{ __('admin.pages.no_description') }}</span>
                                @else
                                    <span class="badge badge-ok">OK</span>
                                @endif
                            </td>
                            @foreach ($languages as $code => $language)
                                @if ($code !== $locale)
                                    @include('admin.languages.cell', [
                                        'translation' => $translations[$page->translation_group][$code] ?? null,
                                        'group' => $translations[$page->translation_group] ?? [],
                                        'editUrl' => fn ($t) => route('admin.pages.edit', $t),
                                        'translateUrl' => route('admin.pages.translate', $page),
                                    ])
                                @endif
                            @endforeach
                            <td class="muted">{{ $page->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $pages->links('pagination::simple-bootstrap-5') }}
@endsection
