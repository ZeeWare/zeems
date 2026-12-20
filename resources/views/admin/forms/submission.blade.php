@extends('admin.layout')

@section('title', $form->name)

@section('content')
    <div class="page-head">
        <h1>{{ $form->name }} <span class="muted small">{{ $submission->created_at?->format('Y-m-d H:i') }}</span></h1>
        <a class="btn btn-secondary" href="{{ route('admin.forms.submissions.index', $form) }}">{{ __('forms.all_submissions') }}</a>
    </div>

    <section class="card">
        <dl class="answers">
            @foreach ($submission->answers() as $answer)
                <dt>{{ $answer['label'] }}</dt>
                <dd style="white-space: pre-wrap">@if ($answer['value'] === '')<span class="muted">–</span>@elseif (filter_var($answer['value'], FILTER_VALIDATE_EMAIL))<a href="mailto:{{ $answer['value'] }}">{{ $answer['value'] }}</a>@else{{ $answer['value'] }}@endif</dd>
            @endforeach
        </dl>
        <p class="hint">
            @if ($submission->page_url){{ __('forms.from_page') }} <a href="{{ $submission->page_url }}" target="_blank" rel="noopener noreferrer">{{ $submission->page_url }}</a>@endif
            @if ($submission->locale) · {{ $submission->locale }}@endif
        </p>
    </section>

    <div class="actions">
        <span>
            @if ($newer)<a class="btn btn-secondary" href="{{ route('admin.forms.submissions.show', [$form, $newer]) }}">← {{ __('forms.newer') }}</a>@endif
            @if ($older)<a class="btn btn-secondary" href="{{ route('admin.forms.submissions.show', [$form, $older]) }}">{{ __('forms.older') }} →</a>@endif
        </span>
        <form method="post" action="{{ route('admin.forms.submissions.destroy', [$form, $submission]) }}" onsubmit="return confirm(@js(__('forms.confirm_delete_submission')))">
            @csrf
            @method('delete')
            <button class="btn btn-danger" type="submit">{{ __('admin.delete') }}</button>
        </form>
    </div>
@endsection
