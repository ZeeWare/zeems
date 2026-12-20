<figure @class(['zeems-image', 'zeems-wide' => $size === 'wide'])>
    <img src="{{ $url }}" alt="{{ $alt }}"@if ($sizes) sizes="{{ $sizes }}"@endif>
    @if ($caption !== '')
        <figcaption>{{ $caption }}</figcaption>
    @endif
</figure>
