<figure class="zeems-embed">
    <div class="zeems-embed-frame" data-zeems-embed="{{ $src }}" data-title="{{ $title }}">
        <button type="button" class="zeems-embed-play">
            <span class="zeems-embed-icon" aria-hidden="true">▶</span>
            <span>{{ __('front.embed.play', ['title' => $title]) }}</span>
            <small>{{ __('front.embed.notice', ['provider' => $provider]) }}</small>
        </button>
    </div>
    <figcaption><a href="{{ $link }}" rel="noopener">{{ __('front.embed.watch', ['provider' => $provider]) }}</a></figcaption>
</figure>
