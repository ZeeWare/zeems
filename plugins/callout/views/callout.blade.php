<aside class="zeems-callout zeems-callout-{{ in_array($tone, ['info', 'tip', 'warning'], true) ? $tone : 'info' }}" role="note">
    @if ($title !== '')
        <p class="zeems-callout-title">{{ $title }}</p>
    @endif
    {!! $html !!}
</aside>
