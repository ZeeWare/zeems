@extends('admin.layout')

@section('title', __('forms.submissions_of', ['name' => $form->name]))

@section('content')
    <div class="page-head">
        <h1>{{ __('forms.submissions_of', ['name' => $form->name]) }}</h1>
        <div>
            @if ($submissions->total() > 0)
                <a class="btn btn-secondary" href="{{ route('admin.forms.submissions.export', $form) }}">{{ __('forms.export') }}</a>
            @endif
            <a class="btn btn-secondary" href="{{ route('admin.forms.edit', $form) }}">{{ __('forms.edit') }}</a>
        </div>
    </div>

    @unless ($form->storesSubmissions())
        <div class="alert alert-info">{{ __('forms.not_stored_hint') }}</div>
    @endunless
    @if ((int) $form->setting('retention_days', 0) > 0)
        <p class="muted">{{ trans_choice('forms.retention_note', (int) $form->setting('retention_days'), ['days' => (int) $form->setting('retention_days')]) }}</p>
    @endif

    <div class="card card-flush">
        @if ($submissions->isEmpty())
            <p class="empty">{{ __('forms.no_submissions') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('forms.sent_at') }}</th>
                        <th>{{ __('forms.answer') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($submissions as $submission)
                        @php($submission->setRelation('form', $form))
                        <tr>
                            <td class="nowrap">
                                <a href="{{ route('admin.forms.submissions.show', [$form, $submission]) }}">{{ $submission->created_at?->format('Y-m-d H:i') }}</a>
                                @if ($submission->read_at === null)<span class="pill">{{ __('forms.new_pill') }}</span>@endif
                            </td>
                            <td>@if ($submission->read_at === null)<strong>{{ $submission->summary() }}</strong>@else{{ $submission->summary() }}@endif</td>
                            <td class="right"><a href="{{ route('admin.forms.submissions.show', [$form, $submission]) }}">{{ __('forms.open') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $submissions->links('pagination::simple-bootstrap-5') }}
@endsection
