<p class="zeems-button-row">
    <a @class(['button', 'button-secondary' => $style === 'secondary']) href="{{ $href }}" data-zeems-event="cta_click"@if ($new_tab) target="_blank" rel="noopener"@endif>{{ $text }}</a>
</p>
