<figure class="zeems-quote">
    <blockquote>
        @foreach (preg_split('/\n\s*\n/', trim($text)) as $paragraph)
            <p>{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
    </blockquote>
    @if ($cite !== '')
        <figcaption>{{ $cite }}</figcaption>
    @endif
</figure>
