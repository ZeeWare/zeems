{{-- Changes AI assistants proposed for a published page or entry ($subject). --}}
@error('proposal')
    <div class="alert alert-error" role="alert">{{ $message }}</div>
@enderror
@foreach ($proposals as $proposal)
    @php($diff = $proposal->diff())
    <section class="card proposal">
        <h2>{{ __('admin.ai.proposal_heading') }}</h2>
        <p class="muted small">
            {{ __('admin.ai.proposal_by', ['name' => $proposal->user?->name ?? '–', 'time' => $proposal->created_at->diffForHumans()]) }}
        </p>
        @if ($proposal->note)
            <p>{{ $proposal->note }}</p>
        @endif

        @if ($diff === [])
            <p class="muted">{{ __('admin.ai.proposal_same') }}</p>
        @else
            <div class="proposal-diff">
                @foreach ($diff as $field => $change)
                    <strong>{{ $change['label'] }}</strong>
                    @if ($change['kind'] === 'blocks')
                        <span class="from">{{ \Illuminate\Support\Str::limit(app(\App\Blocks\BlockRenderer::class)->text($change['from'] ?? []), 300) }}</span>
                        <span class="to">{{ \Illuminate\Support\Str::limit(app(\App\Blocks\BlockRenderer::class)->text($change['to'] ?? []), 300) }}</span>
                    @else
                        <span class="from">{{ is_bool($change['from']) ? ($change['from'] ? '✓' : '–') : ($change['from'] ?? '–') }}</span>
                        <span class="to">{{ is_bool($change['to']) ? ($change['to'] ? '✓' : '–') : ($change['to'] ?? '–') }}</span>
                    @endif
                @endforeach
            </div>
        @endif

        @if (auth()->user()->can('pages.publish') && auth()->user()->can('update', $subject))
            <div class="proposal-actions">
                <form method="post" action="{{ route('admin.proposals.apply', $proposal) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">{{ __('admin.ai.apply') }}</button>
                </form>
                <form method="post" action="{{ route('admin.proposals.discard', $proposal) }}">
                    @csrf
                    <button class="btn btn-secondary" type="submit">{{ __('admin.ai.discard') }}</button>
                </form>
            </div>
            <p class="hint">{{ __('admin.ai.apply_hint') }}</p>
        @endif
    </section>
@endforeach
