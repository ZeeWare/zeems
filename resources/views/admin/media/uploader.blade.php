{{--
    window.zeemsUploadMedia(files, onProgress): sends the files to the media library
    one per request, so a large batch never hits PHP's post_max_size (413). Resolves
    to { items, errors }. Files over the size limit are refused before they are sent.
--}}
@once
<script>
(function () {
    const url = @js(route('admin.media.index'));
    const csrf = @js(csrf_token());
    const maxBytes = @js(\App\Media\MediaManager::maxKb() * 1024);
    const tooLarge = @js(__('admin.media.too_large', ['max' => \App\Media\MediaManager::maxKb() >= 1024 ? round(\App\Media\MediaManager::maxKb() / 1024).' MB' : \App\Media\MediaManager::maxKb().' KB']));
    const failed = @js(__('admin.media.upload_failed'));

    window.zeemsUploadMedia = async function (files, onProgress) {
        files = [...files];
        const items = [];
        const errors = [];

        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            onProgress && onProgress(i, files.length, file);

            if (file.size > maxBytes) {
                errors.push(file.name + ': ' + tooLarge);
                continue;
            }

            const data = new FormData();
            data.append('files[]', file);
            try {
                const res = await fetch(url, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                const body = await res.json().catch(() => ({}));
                items.push(...(body.items || []));
                const problems = body.errors ? (Array.isArray(body.errors) ? body.errors : Object.values(body.errors).flat()) : [];
                if (res.status === 413) {
                    errors.push(file.name + ': ' + tooLarge);
                } else if (problems.length) {
                    errors.push(...problems.map(p => p.startsWith(file.name) ? p : file.name + ': ' + p));
                } else if (!res.ok) {
                    errors.push(file.name + ': ' + (body.message || failed));
                }
            } catch (e) {
                errors.push(file.name + ': ' + failed);
            }
        }

        onProgress && onProgress(files.length, files.length, null);

        return { items, errors };
    };
})();
</script>
@endonce
