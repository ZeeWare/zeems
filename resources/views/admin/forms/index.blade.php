@extends('admin.layout')

@section('title', __('forms.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('forms.heading') }}</h1>
        <a class="btn btn-primary" href="{{ route('admin.forms.create') }}">+ {{ __('forms.new') }}</a>
    </div>
    <p class="muted">{{ __('forms.intro') }}</p>

    @if (in_array($mailer, ['log', 'array'], true))
        <div class="alert alert-info">{{ __('forms.no_mailer') }}</div>
    @endif

    <div class="card card-flush">
        @if ($forms->isEmpty())
            <p class="empty">{{ __('forms.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('forms.name') }}</th>
                        <th>{{ __('forms.handle') }}</th>
                        <th>{{ __('forms.fields') }}</th>
                        <th>{{ __('forms.submissions') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($forms as $form)
                        <tr>
                            <td><a href="{{ route('admin.forms.edit', $form) }}"><strong>{{ $form->name }}</strong></a></td>
                            <td class="mono">{{ $form->handle }}</td>
                            <td>{{ count($form->fieldList()) }}</td>
                            <td>
                                <a href="{{ route('admin.forms.submissions.index', $form) }}">{{ $form->submissions_count }}</a>
                                @if ($form->unread_count > 0)<span class="pill">{{ trans_choice('forms.unread', $form->unread_count, ['count' => $form->unread_count]) }}</span>@endif
                                @unless ($form->storesSubmissions())<span class="muted small">· {{ __('forms.not_stored') }}</span>@endunless
                            </td>
                            <td class="right"><a href="{{ route('admin.forms.edit', $form) }}">{{ __('forms.edit') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
