@props(['languages' => []])
@if (count($languages) > 1 && (bool) \App\Models\Setting::get('site.language_suggestion', true) && ! \App\Support\Viewer::isStaff())
{{--
    A banner that suggests the visitor's own language when this page is in
    another one: from the browser's languages, without redirecting, and only
    until the visitor closes it. Works in static mode too. Themes include it
    with <x-zeems.language-suggestion :languages="$languages" />.
--}}
@php($suggestions = array_map(fn ($l) => [
    'code' => $l['code'],
    'url' => $l['url'],
    'text' => __($l['translated'] ? 'front.language_suggestion.translated' : 'front.language_suggestion.home', ['language' => $l['name']], $l['code']),
    'go' => __('front.language_suggestion.go', ['language' => $l['name']], $l['code']),
    'close' => __('front.language_suggestion.close', [], $l['code']),
    'dir' => \App\Languages\Languages::find($l['code'])?->direction() ?? 'ltr',
], array_values(array_filter($languages, fn ($l) => ! $l['current']))))
<div class="zeems-language-suggestion" id="zeems-language-suggestion" role="region" hidden>
    <p></p>
    <a href="#"></a>
    <button type="button" aria-label=""></button>
</div>
<style>
.zeems-language-suggestion{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;padding:10px 16px;background:#e8f0fe;color:#202124;font:14px/1.5 system-ui,sans-serif}
.zeems-language-suggestion[hidden]{display:none}
.zeems-language-suggestion p{margin:0;flex:1 1 auto}
.zeems-language-suggestion a{font-weight:600;color:#1a73e8}
.zeems-language-suggestion button{font:inherit;font-size:20px;line-height:1;border:0;background:none;color:#5f6368;cursor:pointer;padding:0 4px}
</style>
<script>
(function () {
    var suggestions = @json($suggestions);
    var key = 'zeems-language-suggestion';
    try { if (localStorage.getItem(key)) return; } catch (e) {}
    var wanted = navigator.languages || [navigator.language || ''];
    var current = (document.documentElement.lang || '').toLowerCase();
    var match = null;
    for (var i = 0; i < wanted.length && !match; i++) {
        var code = String(wanted[i]).toLowerCase();
        if (code.split('-')[0] === current.split('-')[0]) return;
        match = suggestions.filter(function (s) { return s.code === code; })[0]
            || suggestions.filter(function (s) { return s.code === code.split('-')[0]; })[0] || null;
    }
    if (!match) return;
    var box = document.getElementById(key);
    box.setAttribute('lang', match.code);
    box.setAttribute('dir', match.dir);
    box.querySelector('p').textContent = match.text;
    var link = box.querySelector('a');
    link.textContent = match.go;
    link.href = match.url;
    link.setAttribute('hreflang', match.code);
    var close = box.querySelector('button');
    close.textContent = '×';
    close.setAttribute('aria-label', match.close);
    close.addEventListener('click', function () {
        box.hidden = true;
        try { localStorage.setItem(key, 'closed'); } catch (e) {}
    });
    box.hidden = false;
})();
</script>
@endif
