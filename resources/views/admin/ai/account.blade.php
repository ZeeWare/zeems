{{-- My account: personal access tokens for AI assistants. --}}
<section class="card" id="ai">
    <h2>{{ __('admin.ai.heading') }}</h2>
    <p class="hint">{{ __('admin.ai.intro', ['role' => $user->roleEnum()->label()]) }}</p>

    @if ($plain = session('new_token'))
        @php($endpoint = url('/mcp'))
        <div class="token-new">
            <p><strong>{{ __('admin.ai.copy_now') }}</strong></p>
            <p><code class="generated-password mono" id="new-token">{{ $plain }}</code></p>

            <h3 class="subhead">{{ __('admin.ai.connect') }}</h3>
            <p class="hint">{{ __('admin.ai.connect_url') }} <code>{{ $endpoint }}</code></p>
            <p class="hint">{{ __('admin.ai.connect_claude_code') }}</p>
            <pre class="code-block">claude mcp add --transport http zeems {{ $endpoint }} --header "Authorization: Bearer {{ $plain }}"</pre>
            <p class="hint">{{ __('admin.ai.connect_json') }}</p>
            <pre class="code-block">{{ json_encode(['mcpServers' => ['zeems' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => 'Bearer '.$plain]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            <p class="hint">{{ __('admin.ai.connect_stdio') }}</p>
            <pre class="code-block">ZEEMS_MCP_TOKEN={{ $plain }} php {{ base_path('artisan') }} zeems:mcp</pre>
        </div>
    @endif

    @if ($tokens->isNotEmpty())
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('admin.ai.token_name') }}</th>
                    <th>{{ __('admin.ai.last_used') }}</th>
                    <th>{{ __('admin.ai.expires') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tokens as $token)
                    <tr>
                        <td><strong>{{ $token->name }}</strong> <span class="muted mono small">{{ $token->prefix }}…</span></td>
                        <td class="muted">{{ $token->last_used_at?->diffForHumans() ?? __('admin.ai.never_used') }}</td>
                        <td @class(['muted' => ! $token->isExpired(), 'error-text' => $token->isExpired()])>
                            {{ $token->expires_at ? ($token->isExpired() ? __('admin.ai.expired') : $token->expires_at->isoFormat('LL')) : __('admin.ai.no_expiry') }}
                        </td>
                        <td class="num">
                            <form method="post" action="{{ route('admin.tokens.destroy', $token) }}" onsubmit="return confirm(@js(__('admin.ai.confirm_revoke', ['name' => $token->name])))">
                                @csrf
                                @method('delete')
                                <button class="btn btn-danger btn-small" type="submit">{{ __('admin.ai.revoke') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <form method="post" action="{{ route('admin.tokens.store') }}" class="token-form">
        @csrf
        <div class="row">
            @include('install.partials.input', ['name' => 'token_name', 'label' => __('admin.ai.token_name'), 'value' => '', 'required' => true, 'hint' => __('admin.ai.token_name_hint')])
            <div class="field">
                <label for="expires">{{ __('admin.ai.expires') }}</label>
                <select id="expires" name="expires">
                    @foreach ([30, 90, 365] as $days)
                        <option value="{{ $days }}" @selected($days === 90)>{{ trans_choice('admin.ai.days', $days, ['count' => $days]) }}</option>
                    @endforeach
                    <option value="never">{{ __('admin.ai.no_expiry') }}</option>
                </select>
            </div>
        </div>
        <button class="btn btn-primary" type="submit">{{ __('admin.ai.create_token') }}</button>
    </form>

    @if ($activity->isNotEmpty())
        <h3 class="subhead">{{ __('admin.ai.your_activity') }}</h3>
        @include('admin.ai.activity', ['activity' => $activity, 'showUser' => false])
    @endif
</section>
