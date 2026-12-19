@extends('admin.layout')

@section('title', __('admin.redirects.heading'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.redirects.heading') }}</h1>
    </div>
    <p class="muted">{{ __('admin.redirects.intro') }}</p>

    <section class="card">
        <form method="post" action="{{ route('admin.redirects.store') }}" class="inline-form">
            @csrf
            @include('install.partials.input', ['name' => 'from_path', 'label' => __('admin.redirects.from'), 'value' => '', 'hint' => '/gammal-sida'])
            @include('install.partials.input', ['name' => 'to_path', 'label' => __('admin.redirects.to'), 'value' => '', 'hint' => '/ny-sida, https://…'])
            <div class="field">
                <label for="status_code">{{ __('admin.redirects.type') }}</label>
                <select id="status_code" name="status_code">
                    <option value="301">301 – {{ __('admin.redirects.permanent') }}</option>
                    <option value="302">302 – {{ __('admin.redirects.temporary') }}</option>
                </select>
            </div>
            <div class="field">
                <label>&nbsp;</label>
                <button class="btn btn-primary" type="submit">{{ __('admin.redirects.add') }}</button>
            </div>
        </form>
    </section>

    <div class="card card-flush" style="margin-top:16px">
        @if ($redirects->isEmpty())
            <p class="empty">{{ __('admin.redirects.empty') }}</p>
        @else
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('admin.redirects.from') }}</th>
                        <th>{{ __('admin.redirects.to') }}</th>
                        <th>{{ __('admin.redirects.type') }}</th>
                        <th>{{ __('admin.redirects.hits') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($redirects as $redirect)
                        <tr>
                            <td class="mono">{{ $redirect->from_path }}</td>
                            <td class="mono">{{ $redirect->to_path }}</td>
                            <td>
                                {{ $redirect->status_code }}
                                @if ($redirect->automatic)<span class="pill">{{ __('admin.redirects.automatic') }}</span>@endif
                            </td>
                            <td>{{ $redirect->hits }}</td>
                            <td class="right">
                                <form method="post" action="{{ route('admin.redirects.destroy', $redirect) }}">
                                    @csrf
                                    @method('delete')
                                    <button class="link-danger" type="submit">{{ __('admin.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    {{ $redirects->links('pagination::simple-bootstrap-5') }}
@endsection
