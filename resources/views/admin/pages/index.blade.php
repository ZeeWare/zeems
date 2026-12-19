@extends('admin.layout')

@section('title', __('admin.pages.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.pages.heading') }}</h1>
        <a class="btn btn-primary" href="{{ route('admin.pages.create') }}">{{ __('admin.pages.new') }}</a>
    </div>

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
                        <th>{{ __('admin.pages.seo') }}</th>
                        <th>{{ __('admin.pages.updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pages as $page)
                        <tr>
                            <td>
                                <a href="{{ route('admin.pages.edit', $page) }}"><strong>{{ $page->title }}</strong></a>
                                @if ($page->is_home)<span class="pill">{{ __('admin.pages.home') }}</span>@endif
                            </td>
                            <td class="muted mono">{{ $page->path() }}</td>
                            <td>
                                <span @class(['badge', 'badge-ok' => $page->isPublished(), 'badge-warn' => ! $page->isPublished()])>
                                    {{ __('admin.pages.statuses.'.($page->isPublished() ? 'published' : ($page->status === 'published' ? 'scheduled' : 'draft'))) }}
                                </span>
                            </td>
                            <td>
                                @if ($page->noindex)
                                    <span class="badge badge-warn">noindex</span>
                                @elseif (! $page->meta_description)
                                    <span class="badge badge-warn">{{ __('admin.pages.no_description') }}</span>
                                @else
                                    <span class="badge badge-ok">OK</span>
                                @endif
                            </td>
                            <td class="muted">{{ $page->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $pages->links('pagination::simple-bootstrap-5') }}
@endsection
