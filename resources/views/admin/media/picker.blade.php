{{--
    Media picker dialog. Open it with a button:
      data-media-pick="insert:#content"  inserts Markdown at the cursor in #content
      data-media-pick="url:#og_image"     puts the file's URL in #og_image
    or from a script: window.zeemsPickMedia(item => …)
--}}
<dialog class="picker" id="media-picker" aria-labelledby="media-picker-title">
    <div class="picker-head">
        <h2 id="media-picker-title">{{ __('admin.media.pick') }}</h2>
        <button type="button" class="btn btn-secondary" data-picker-close>{{ __('admin.close') }}</button>
    </div>
    <div class="picker-tools">
        <input type="search" placeholder="{{ __('admin.media.search') }}" data-picker-search>
        <label class="btn btn-primary">
            {{ __('admin.media.upload') }}
            <input type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" hidden data-picker-upload>
        </label>
    </div>
    <p class="alert alert-error" hidden data-picker-error></p>
    <ul class="media-grid picker-grid" data-picker-grid></ul>
</dialog>

<script>
(function () {
    const dialog = document.getElementById('media-picker');
    const grid = dialog.querySelector('[data-picker-grid]');
    const error = dialog.querySelector('[data-picker-error]');
    const csrf = @js(csrf_token());
    const listUrl = @js(route('admin.media.index'));
    const noAlt = @js(__('admin.media.no_alt'));
    let target = null;

    async function load(q) {
        const res = await fetch(listUrl + '?q=' + encodeURIComponent(q || ''), { headers: { Accept: 'application/json' } });
        render(await res.json());
    }

    function render(items) {
        grid.innerHTML = '';
        items.forEach(item => {
            const li = document.createElement('li');
            const b = document.createElement('button');
            b.type = 'button';
            if (item.image) {
                const img = document.createElement('img');
                img.src = item.thumb; img.alt = item.alt || ''; img.loading = 'lazy';
                b.appendChild(img);
            } else {
                const s = document.createElement('span'); s.className = 'file-icon'; s.textContent = 'PDF'; b.appendChild(s);
            }
            const name = document.createElement('span'); name.className = 'media-name'; name.textContent = item.name;
            b.appendChild(name);
            if (item.image && !item.alt) {
                const w = document.createElement('span'); w.className = 'badge badge-warn'; w.textContent = noAlt; b.appendChild(w);
            }
            b.addEventListener('click', () => choose(item));
            li.appendChild(b);
            grid.appendChild(li);
        });
    }

    function choose(item) {
        if (typeof target === 'function') {
            dialog.close();
            target(item);
            return;
        }
        const [mode, selector] = target.split(':');
        const field = document.querySelector(selector);
        if (mode === 'url') {
            field.value = item.url;
        } else {
            const text = (field.selectionStart > 0 ? '\n\n' : '') + item.markdown + '\n\n';
            field.setRangeText(text, field.selectionStart, field.selectionEnd, 'end');
        }
        field.dispatchEvent(new Event('input', { bubbles: true }));
        dialog.close();
        field.focus();
    }

    function open(what) {
        target = what;
        error.hidden = true;
        dialog.showModal();
        load('');
    }

    window.zeemsPickMedia = open;

    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-media-pick]');
        if (btn) open(btn.dataset.mediaPick);
    });

    dialog.querySelector('[data-picker-close]').addEventListener('click', () => dialog.close());
    let timer;
    dialog.querySelector('[data-picker-search]').addEventListener('input', e => {
        clearTimeout(timer); timer = setTimeout(() => load(e.target.value), 250);
    });

    dialog.querySelector('[data-picker-upload]').addEventListener('change', async e => {
        const data = new FormData();
        [...e.target.files].forEach(f => data.append('files[]', f));
        error.hidden = true;
        const res = await fetch(listUrl, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
        const body = await res.json().catch(() => ({}));
        const problems = body.errors ? (Array.isArray(body.errors) ? body.errors : Object.values(body.errors).flat()) : [];
        if (problems.length) { error.textContent = problems.join(' '); error.hidden = false; }
        e.target.value = '';
        load('');
    });
})();
</script>
