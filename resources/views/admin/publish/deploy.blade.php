{{-- Send the built site to FTP, SFTP, S3, Netlify, Cloudflare Pages or Git. --}}
@php($current = (string) old('type', $deploy['type'] ?? ''))
<section class="card deploy" id="deploy">
    <h2>{{ __('admin.deploy.heading') }}</h2>
    <p class="muted">{{ __('admin.deploy.intro') }}</p>

    @error('deploy')
        <div class="alert alert-error" role="alert">{{ $message }}</div>
    @enderror
    @if (session('deployed'))
        <div class="alert alert-success" role="status">{{ session('deployed') }}</div>
    @endif

    <div class="grid-2 grid-even">
        @cannot('deploy.configure')
            <div>
                @unless ($deploy['type'])
                    <p class="muted">{{ __('admin.deploy.admin_only') }}</p>
                @endunless
            </div>
        @else
        <form method="post" action="{{ route('admin.publish.target') }}" data-deploy-form>
            @csrf
            @method('put')

            <div class="field">
                <label for="deploy-type">{{ __('admin.deploy.type') }}</label>
                <select id="deploy-type" name="type" data-deploy-type>
                    @foreach (__('admin.deploy.types') as $value => $label)
                        <option value="{{ $value }}" @selected($current === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @foreach ($deploy['types'] as $type => $target)
                <fieldset class="deploy-fields" data-deploy-fields="{{ $type }}" @if ($current !== $type) hidden disabled @endif>
                    @if ($type === 'ftp' && ! $deploy['ftp'])
                        <div class="alert alert-warning">{{ __('admin.deploy.no_ftp') }}</div>
                    @endif
                    @foreach ($target['fields'] as $name => $field)
                        @php($key = "$type.$name")
                        @php($id = "deploy-$type-$name")
                        @php($secret = $field['secret'] ?? false)
                        @php($stored = in_array($name, $target['stored'], true))
                        {{-- Texts for one type ("hints.git.token") come before the shared ones ("hints.token"). --}}
                        @php($hint = collect(["admin.deploy.hints.$type.$name", "admin.deploy.hints.$name"])->first(fn ($k) => \Illuminate\Support\Facades\Lang::has($k) && is_string(__($k))))
                        @php($hint = $hint ? __($hint) : null)
                        @php($label = __(\Illuminate\Support\Facades\Lang::has("admin.deploy.fields.$type.$name") ? "admin.deploy.fields.$type.$name" : "admin.deploy.fields.$name"))
                        @if ($field['input'] === 'checkbox')
                            <label class="checkbox">
                                <input type="hidden" name="{{ $type }}[{{ $name }}]" value="0">
                                <input type="checkbox" name="{{ $type }}[{{ $name }}]" value="1" @checked(old($key, $target['values'][$name]))>
                                {{ $label }}
                            </label>
                            @if ($hint)
                                <p class="hint deploy-hint">{{ $hint }}</p>
                            @endif
                        @else
                            <div class="field @if ($name === 'port') field-narrow @endif">
                                <label for="{{ $id }}">{{ $label }}</label>
                                @if ($field['input'] === 'textarea')
                                    <textarea id="{{ $id }}" name="{{ $type }}[{{ $name }}]" rows="4" class="mono" spellcheck="false" autocomplete="off"
                                        placeholder="{{ $stored ? __('admin.deploy.secret_kept') : '-----BEGIN OPENSSH PRIVATE KEY-----' }}" @error($key) aria-invalid="true" @enderror></textarea>
                                @else
                                    <input id="{{ $id }}" name="{{ $type }}[{{ $name }}]"
                                        type="{{ $field['input'] === 'url' ? 'text' : $field['input'] }}"
                                        @if ($field['input'] === 'url') inputmode="url" @endif
                                        value="{{ $secret ? '' : old($key, $target['values'][$name]) }}"
                                        @if ($secret) autocomplete="new-password" @if ($stored) placeholder="{{ __('admin.deploy.secret_kept') }}" @endif @else autocomplete="off" @endif
                                        @if (in_array($name, ['fingerprint', 'site_id', 'access_key', 'host', 'bucket', 'account_id', 'project', 'url', 'branch', 'folder'], true)) class="mono" spellcheck="false" @endif
                                        @if (($field['required'] ?? false) && ! $stored) required @endif
                                        @error($key) aria-invalid="true" @enderror>
                                @endif
                                @if ($secret && $stored && ! ($field['required'] ?? false))
                                    <label class="checkbox forget"><input type="checkbox" name="forget[]" value="{{ $name }}"> {{ __('admin.deploy.forget') }}</label>
                                @endif
                                @error($key)
                                    <div class="error">{{ $message }}</div>
                                @else
                                    @if ($hint)
                                        <div class="hint">{{ $hint }}</div>
                                    @endif
                                @enderror
                            </div>
                        @endif
                    @endforeach
                </fieldset>
            @endforeach

            <label class="checkbox" data-deploy-auto @if ($current === '') hidden @endif>
                <input type="hidden" name="auto" value="0">
                <input type="checkbox" name="auto" value="1" @checked(old('auto', $deploy['auto']))>
                {{ __('admin.deploy.auto') }}
            </label>

            <div class="actions">
                <span></span>
                <button class="btn btn-secondary" type="submit">{{ __('admin.deploy.save') }}</button>
            </div>
        </form>
        @endcannot

        <div class="deploy-status">
            @if ($deploy['type'])
                <table class="summary">
                    <tr><th>{{ __('admin.deploy.type') }}</th><td class="mono">{{ $deploy['description'] }}</td></tr>
                    <tr>
                        <th>{{ __('admin.deploy.last') }}</th>
                        <td>
                            @if (! $deploy['last'])
                                <span class="muted">{{ __('admin.deploy.never') }}</span>
                            @else
                                {{ \Illuminate\Support\Carbon::parse($deploy['last']['finished_at'])->diffForHumans() }}
                                @if ($deploy['last']['ok'])
                                    <div class="hint">{{ __('admin.deploy.last_ok', [
                                        'uploaded' => $deploy['last']['uploaded'],
                                        'deleted' => $deploy['last']['deleted'],
                                        'unchanged' => $deploy['last']['unchanged'],
                                        'size' => \App\Http\Controllers\Admin\PublishController::size($deploy['last']['bytes']),
                                        'seconds' => $deploy['last']['seconds'],
                                    ]) }}</div>
                                    @if (! empty($deploy['last']['url']))
                                        <div class="hint"><a href="{{ $deploy['last']['url'] }}" target="_blank" rel="noopener">{{ $deploy['last']['url'] }}</a></div>
                                    @endif
                                @else
                                    <div class="error-text">{{ __('admin.deploy.last_failed', ['error' => $deploy['last']['error']]) }}</div>
                                @endif
                                {{-- Languages with their own domain, each sent to its own target. --}}
                                @foreach ($deploy['last']['domains'] ?? [] as $host => $domain)
                                    <div @class(['hint' => $domain['ok'], 'error-text' => ! $domain['ok']])>
                                        <span class="mono">{{ $host }}</span>:
                                        {{ $domain['ok'] ? __('admin.deploy.domain_ok', ['uploaded' => $domain['uploaded'] ?? 0]) : $domain['error'] }}
                                    </div>
                                @endforeach
                            @endif
                        </td>
                    </tr>
                </table>

                <form method="post" action="{{ route('admin.publish.deploy') }}" data-busy="{{ __('admin.deploy.sending') }}">
                    @csrf
                    <label class="checkbox"><input type="checkbox" name="all" value="1"> {{ __('admin.deploy.all') }}</label>
                    <div class="actions">
                        <button class="btn btn-secondary" type="submit" formaction="{{ route('admin.publish.check') }}">{{ __('admin.deploy.check') }}</button>
                        <button class="btn btn-primary" type="submit" @disabled(! $built)>{{ __('admin.deploy.send') }}</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</section>

<script>
    (() => {
        const form = document.querySelector('[data-deploy-form]');
        const select = form?.querySelector('[data-deploy-type]');
        select?.addEventListener('change', () => {
            form.querySelectorAll('[data-deploy-fields]').forEach((set) => {
                const on = set.dataset.deployFields === select.value;
                set.hidden = !on;
                set.disabled = !on;
            });
            form.querySelector('[data-deploy-auto]').hidden = select.value === '';
        });

        document.querySelectorAll('form[data-busy]').forEach((f) => f.addEventListener('submit', (e) => {
            const button = e.submitter;
            setTimeout(() => {
                f.querySelectorAll('button').forEach((b) => { b.disabled = true; });
                if (button && !button.hasAttribute('formaction')) button.textContent = f.dataset.busy;
            });
        }));
    })();
</script>
