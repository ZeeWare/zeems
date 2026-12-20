<footer class="site-footer">
    <div class="container footer-inner">
        <span>© {{ date('Y') }} {{ $site['name'] }}</span>
        <span>
            @if (app(\App\Seo\Analytics::class)->enabled() && app(\App\Seo\Analytics::class)->consentRequired())
                <a href="#" data-zeems-consent>{{ __('front.consent.settings') }}</a> ·
            @endif
            <a href="https://github.com/znibblol/zeems">{{ __('front.powered_by') }}</a>
        </span>
    </div>
</footer>
