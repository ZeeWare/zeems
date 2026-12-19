@extends('install.layout')

@section('content')
    <h1>{{ __('installer.requirements.heading') }}</h1>
    <p class="muted">{{ __('installer.requirements.intro') }}</p>

    @unless ($passes)
        <div class="alert alert-error" role="alert">{{ __('installer.requirements.failed') }}</div>
    @endunless

    @foreach ([true => 'required', false => 'recommended'] as $required => $group)
        <h2>{{ __('installer.requirements.'.$group) }}</h2>
        <ul class="checks">
            @foreach (array_filter($checks, fn ($c) => $c['required'] === (bool) $required) as $check)
                <li>
                    <span class="label">{{ $check['label'] }}</span>
                    <span>
                        @if ($check['detail'] && $check['ok'])<span class="muted small">{{ $check['detail'] }}</span>@endif
                        @if ($check['ok'])
                            <span class="badge badge-ok">OK</span>
                        @elseif ($check['required'])
                            <span class="badge badge-fail">✕</span>
                        @else
                            <span class="badge badge-warn">!</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endforeach

    @if (collect($checks)->contains(fn ($c) => ! $c['required'] && ! $c['ok']))
        <p class="muted small">{{ __('installer.requirements.warnings') }}</p>
    @endif

    <form method="post" action="{{ route('install.requirements') }}">
        @csrf
        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.welcome') }}">{{ __('installer.back') }}</a>
            @if ($passes)
                <button class="btn btn-primary" type="submit">{{ __('installer.next') }}</button>
            @else
                <a class="btn btn-primary" href="{{ route('install.requirements') }}">{{ __('installer.requirements.recheck') }}</a>
            @endif
        </div>
    </form>
@endsection
