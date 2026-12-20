{{-- Loads a video player when the visitor presses play. Printed once per page. --}}
<script>
if (!window.zeemsEmbeds) {
    window.zeemsEmbeds = true;
    document.addEventListener('click', function (e) {
        var button = e.target.closest && e.target.closest('.zeems-embed-play');
        if (!button) return;
        var frame = button.parentNode, iframe = document.createElement('iframe');
        iframe.src = frame.dataset.zeemsEmbed;
        iframe.title = frame.dataset.title;
        iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        iframe.allowFullscreen = true;
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        frame.replaceChildren(iframe);
    });
}
</script>
