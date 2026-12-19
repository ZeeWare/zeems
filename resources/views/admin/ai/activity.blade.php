<table class="table ai-log">
    <thead>
        <tr>
            <th>{{ __('admin.ai.when') }}</th>
            @if ($showUser)<th>{{ __('admin.ai.user') }}</th>@endif
            <th>{{ __('admin.ai.tool') }}</th>
            <th>{{ __('admin.ai.outcome') }}</th>
            <th>{{ __('admin.ai.details') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($activity as $entry)
            <tr>
                <td class="muted" title="{{ $entry->created_at->toDateTimeString() }}">{{ $entry->created_at->diffForHumans() }}</td>
                @if ($showUser)
                    <td>{{ $entry->user?->name ?? '–' }} <span class="muted small">{{ $entry->token_name }}</span></td>
                @endif
                <td class="mono small">
                    {{ $entry->tool }}
                    @if ($entry->subject_type === 'page' && $entry->subject_id)
                        · <a href="{{ route('admin.pages.edit', $entry->subject_id) }}">#{{ $entry->subject_id }}</a>
                    @endif
                </td>
                <td>
                    <span @class(['badge', 'badge-ok' => $entry->outcome === 'ok', 'badge-fail' => $entry->outcome === 'error', 'badge-warn' => $entry->outcome === 'denied', 'badge-info' => $entry->outcome === 'proposed'])>{{ __('admin.ai.outcomes.'.$entry->outcome) }}</span>
                </td>
                <td class="small">
                    @if ($entry->message)<div>{{ \Illuminate\Support\Str::limit($entry->message, 200) }}</div>@endif
                    @if ($entry->arguments)
                        <details><summary class="muted">{{ __('admin.ai.arguments') }}</summary><pre class="code-block">{{ json_encode($entry->arguments, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
