{{--
    ZeeMS <head> tags: SEO, social cards, structured data and Google Analytics 4.
    Themes include it with <x-zeems.head :seo="$seo" />.
--}}
@props(['seo'])
@php($analytics = app(\App\Seo\Analytics::class))
@php($themeSettings = app(\App\Theme\ThemeSettings::class))
@php($icon = $themeSettings->icon())
@php($themeCss = $themeSettings->css())
<title>{{ $seo->title }}</title>
@if ($seo->description)
<meta name="description" content="{{ $seo->description }}">
@endif
@if ($seo->canonical)
<link rel="canonical" href="{{ $seo->canonical }}">
@endif
@foreach ($seo->hreflangs() as $alternate)
<link rel="alternate" hreflang="{{ $alternate['hreflang'] }}" href="{{ $alternate['url'] }}">
@endforeach
@foreach ($seo->feeds as $feed)
<link rel="alternate" type="application/rss+xml" title="{{ $feed['title'] }}" href="{{ $feed['url'] }}">
@endforeach
@if ($seo->prev)
<link rel="prev" href="{{ $seo->prev }}">
@endif
@if ($seo->next)
<link rel="next" href="{{ $seo->next }}">
@endif
<meta name="robots" content="{{ $seo->noindex ? 'noindex, follow' : 'index, follow, max-image-preview:large' }}">
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:title" content="{{ $seo->title }}">
@if ($seo->description)
<meta property="og:description" content="{{ $seo->description }}">
@endif
@if ($seo->canonical)
<meta property="og:url" content="{{ $seo->canonical }}">
@endif
<meta property="og:site_name" content="{{ \App\Seo\SeoMeta::siteName() }}">
<meta property="og:locale" content="{{ $seo->ogLocale() }}">
@foreach ($seo->ogLocaleAlternates() as $ogLocale)
<meta property="og:locale:alternate" content="{{ $ogLocale }}">
@endforeach
@if ($seo->image)
<meta property="og:image" content="{{ $seo->image }}">
<meta name="twitter:card" content="summary_large_image">
@else
<meta name="twitter:card" content="summary">
@endif
<link rel="sitemap" type="application/xml" href="{{ url('sitemap.xml') }}">
@if ($icon)
<link rel="icon" href="{{ $icon['url'] }}"@if ($icon['type']) type="{{ $icon['type'] }}"@endif>
<link rel="apple-touch-icon" href="{{ $icon['url'] }}">
@endif
@if ($themeCss !== '')
<style id="zeems-theme">{!! $themeCss !!}</style>
@endif
@foreach ($seo->jsonLd as $data)
<script type="application/ld+json">{!! $seo->jsonLdScript($data) !!}</script>
@endforeach
@if ($analytics->enabled())
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
@if ($analytics->consentRequired())
gtag('consent', 'default', {
    ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
    analytics_storage: 'denied', wait_for_update: 500
});
try { if (localStorage.getItem('zeems-consent') === 'granted') gtag('consent', 'update', { analytics_storage: 'granted' }); } catch (e) {}
@endif
gtag('js', new Date());
gtag('config', @js($analytics->measurementId()));
// Button blocks: clicks are sent as a "cta_click" event.
document.addEventListener('click', function (e) {
    var link = e.target.closest && e.target.closest('[data-zeems-event]');
    if (link) gtag('event', link.getAttribute('data-zeems-event'), { link_text: link.textContent.trim(), link_url: link.href });
});
</script>
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $analytics->measurementId() }}"></script>
@endif
{{ app(\App\Plugins\Hooks::class)->render('head', ['seo' => $seo]) }}
