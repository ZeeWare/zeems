{{--
    Cookie banner for Google Analytics Consent Mode v2. Themes include it at the
    end of <body> with <x-zeems.consent />. Any element with the attribute
    data-zeems-consent opens it again, so visitors can change their choice.
--}}
@php($analytics = app(\App\Seo\Analytics::class))
@if ($analytics->enabled() && $analytics->consentRequired())
<div class="zeems-consent" id="zeems-consent" role="dialog" aria-live="polite" aria-label="{{ __('front.consent.title') }}" hidden>
    <p>{{ \App\Models\Setting::get('ga4.consent_text') ?: __('front.consent.text') }}</p>
    <div class="zeems-consent-actions">
        <button type="button" data-choice="denied">{{ __('front.consent.reject') }}</button>
        <button type="button" data-choice="granted">{{ __('front.consent.accept') }}</button>
    </div>
</div>
<style>
.zeems-consent{position:fixed;inset:auto 16px 16px 16px;max-width:560px;margin:0 auto;z-index:9999;background:#fff;color:#202124;border-radius:12px;padding:16px 20px;box-shadow:0 4px 24px rgba(0,0,0,.18);font:14px/1.5 system-ui,sans-serif}
.zeems-consent p{margin:0 0 12px}
.zeems-consent-actions{display:flex;gap:8px;justify-content:flex-end}
.zeems-consent button{font:inherit;font-weight:500;padding:8px 18px;border-radius:6px;border:1px solid #dadce0;background:#fff;color:#1a73e8;cursor:pointer}
.zeems-consent button[data-choice=granted]{background:#1a73e8;border-color:#1a73e8;color:#fff}
</style>
<script>
(function () {
    var banner = document.getElementById('zeems-consent');
    var stored = null;
    try { stored = localStorage.getItem('zeems-consent'); } catch (e) {}
    if (!stored) banner.hidden = false;

    banner.addEventListener('click', function (e) {
        var choice = e.target.getAttribute('data-choice');
        if (!choice) return;
        try { localStorage.setItem('zeems-consent', choice); } catch (e) {}
        gtag('consent', 'update', { analytics_storage: choice });
        banner.hidden = true;
    });

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-zeems-consent]')) { e.preventDefault(); banner.hidden = false; }
    });
})();
</script>
@endif
{{ app(\App\Plugins\Hooks::class)->render('body_end') }}
