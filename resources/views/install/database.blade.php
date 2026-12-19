@extends('install.layout')

@section('content')
    <h1>{{ __('installer.database.heading') }}</h1>
    <p class="muted">{{ __('installer.database.intro') }}</p>

    @error('connection')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror

    <form method="post" action="{{ route('install.database') }}" id="db-form">
        @csrf
        <div class="field">
            <label>{{ __('installer.database.driver') }}</label>
            <div class="options" style="grid-template-columns: repeat(3, 1fr)">
                @foreach ($drivers as $value => $label)
                    <label class="option">
                        <input type="radio" name="driver" value="{{ $value }}" @checked(old('driver', $values['driver']) === $value)>
                        <strong>{{ $label }}</strong>
                    </label>
                @endforeach
            </div>
        </div>

        <div data-server>
            <div class="row-3-1">
                @include('install.partials.input', ['name' => 'host', 'label' => __('installer.database.host'), 'value' => $values['host']])
                @include('install.partials.input', ['name' => 'port', 'label' => __('installer.database.port'), 'value' => $values['port'], 'type' => 'number'])
            </div>
            @include('install.partials.input', ['name' => 'database', 'label' => __('installer.database.name'), 'value' => $values['database'], 'id' => 'database-server'])
            <div class="row">
                @include('install.partials.input', ['name' => 'username', 'label' => __('installer.database.username'), 'value' => $values['username'], 'autocomplete' => 'off'])
                @include('install.partials.input', ['name' => 'password', 'label' => __('installer.database.password'), 'value' => '', 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('installer.database.password_hint')])
            </div>
        </div>

        <div data-sqlite hidden>
            @include('install.partials.input', [
                'name' => 'database', 'id' => 'database-sqlite',
                'label' => __('installer.database.sqlite_path'),
                'value' => $values['driver'] === 'sqlite' ? $values['database'] : '',
                'hint' => __('installer.database.sqlite_hint', ['path' => $sqlitePath]),
            ])
        </div>

        @include('install.partials.input', ['name' => 'prefix', 'label' => __('installer.database.prefix'), 'value' => $values['prefix'], 'hint' => __('installer.database.prefix_hint')])

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('install.requirements') }}">{{ __('installer.back') }}</a>
            <button class="btn btn-primary" type="submit">{{ __('installer.database.test') }}</button>
        </div>
    </form>

    <script>
        (function () {
            const form = document.getElementById('db-form');
            const server = form.querySelector('[data-server]');
            const sqlite = form.querySelector('[data-sqlite]');
            const port = form.querySelector('[name=port]');

            function update() {
                const isSqlite = form.querySelector('[name=driver]:checked')?.value === 'sqlite';
                server.hidden = isSqlite;
                sqlite.hidden = !isSqlite;
                // Only the visible "database" field is submitted.
                server.querySelectorAll('input').forEach(i => i.disabled = isSqlite);
                sqlite.querySelectorAll('input').forEach(i => i.disabled = !isSqlite);
                if (!port.value) port.value = 3306;
            }

            form.querySelectorAll('[name=driver]').forEach(r => r.addEventListener('change', update));
            update();
        })();
    </script>
@endsection
