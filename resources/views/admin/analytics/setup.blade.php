@extends('admin.layout')

@section('title', __('admin.analytics.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.analytics.heading') }}</h1>
    </div>

    <section class="card setup">
        <h2>{{ __('admin.analytics.setup_heading') }}</h2>
        <p>{{ __('admin.analytics.setup_intro') }}</p>

        @unless ($measurementId)
            <div class="alert alert-warning">{{ __('admin.analytics.setup_no_tag') }} @can('settings.manage')<a href="{{ route('admin.settings.edit') }}#analytics">{{ __('admin.dashboard.ga_setup') }}</a>@endcan</div>
        @endunless

        <ol class="steps">
            @foreach (__('admin.analytics.setup_steps') as $step)
                <li>{!! \Illuminate\Support\Str::inlineMarkdown(e($step)) !!}</li>
            @endforeach
        </ol>

        <p class="muted">{{ __('admin.analytics.setup_privacy') }}</p>
        @can('settings.manage')
            <a class="btn btn-primary" href="{{ route('admin.settings.edit') }}#statistics">{{ __('admin.analytics.setup_button') }}</a>
        @else
            <p class="muted">{{ __('admin.analytics.setup_ask_admin') }}</p>
        @endcan
    </section>
@endsection
