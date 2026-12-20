/*
 * ZeeMS block editor. Plain JavaScript, no build step.
 *
 * The editor is built from the block types' field descriptions (see
 * app/Blocks/Block.php). The page itself is the source of truth: every block
 * is a <section class="block" data-scope> whose fields carry data-field, and
 * the blocks are read back into JSON when the form is sent.
 */
(function () {
    'use strict';

    const cfg = window.ZeemsBlocks;
    const root = document.querySelector('[data-blocks-editor]');
    if (!cfg || !root) return;

    const t = cfg.i18n;
    const list = root.querySelector('[data-blocks-list]');
    const end = root.querySelector('[data-blocks-end]');
    const input = root.querySelector('[data-blocks-input]');
    const previewSubmit = root.querySelector('[data-blocks-preview-submit]');
    const form = input.form;
    const types = {};
    cfg.types.forEach(type => { types[type.type] = type; });
    let dirty = false;

    // ---------------------------------------------------------------- helpers

    function h(tag, props, ...children) {
        const node = document.createElement(tag);
        Object.entries(props || {}).forEach(([key, value]) => {
            if (value === null || value === undefined || value === false) return;
            if (key === 'class') node.className = value;
            else if (key === 'text') node.textContent = value;
            else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
            else node.setAttribute(key, value === true ? '' : value);
        });
        children.flat().forEach(child => { if (child !== null && child !== undefined && child !== false) node.append(child); });
        return node;
    }

    function uid() {
        return Math.random().toString(36).slice(2, 10);
    }

    function iconButton(icon, label, onclick) {
        return h('button', { type: 'button', class: 'block-btn', title: label, 'aria-label': label, onclick, text: icon });
    }

    function changed() {
        dirty = true;
        form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function grow(textarea) {
        if (!textarea.isConnected) return;
        textarea.style.height = 'auto';
        textarea.style.height = (textarea.scrollHeight + 2) + 'px';
    }

    function absolute(src) {
        return src && src.startsWith('/') ? cfg.baseUrl + src : src;
    }

    function moveSibling(el, direction, selector) {
        let sibling = direction < 0 ? el.previousElementSibling : el.nextElementSibling;
        while (sibling && !sibling.matches(selector)) {
            sibling = direction < 0 ? sibling.previousElementSibling : sibling.nextElementSibling;
        }
        if (!sibling) return;
        direction < 0 ? sibling.before(el) : sibling.after(el);
        el.classList.remove('moved');
        void el.offsetWidth;
        el.classList.add('moved');
        changed();
    }

    function emptyValue(field) {
        if (field.default !== undefined) return field.default;
        if (field.kind === 'items') return [];
        if (field.kind === 'checkbox') return false;
        if (field.kind === 'select') return Object.keys(field.options)[0];
        return '';
    }

    // ----------------------------------------------------------------- fields

    function field(def, value, blockLabel) {
        const id = 'bf-' + uid();
        const wrap = h('div', {
            class: 'bf bf-' + def.kind + (def.style ? ' bf-style-' + def.style : '') + (def.inline ? ' bf-inline' : ''),
            'data-field': def.name,
            'data-kind': def.kind,
        });
        const hideLabel = def.inline || def.style || def.label === blockLabel || def.label === def.placeholder;
        const label = h('label', { for: id, class: hideLabel ? 'visually-hidden' : 'bf-label', text: def.label });

        switch (def.kind) {
            case 'select': {
                const select = h('select', { id }, Object.entries(def.options).map(([key, text]) => h('option', { value: key, text })));
                select.value = String(value);
                wrap.append(label, select);
                break;
            }
            case 'checkbox': {
                const box = h('input', { type: 'checkbox', id });
                box.checked = !!value;
                wrap.append(h('label', { class: 'checkbox', for: id }, box, def.label));
                break;
            }
            case 'textarea':
            case 'markdown':
            case 'code': {
                const area = h('textarea', {
                    id,
                    rows: def.rows || (def.kind === 'code' ? 6 : 3),
                    placeholder: def.placeholder,
                    class: def.kind === 'code' ? 'mono' : null,
                    spellcheck: def.kind === 'code' ? 'false' : null,
                });
                area.value = value || '';
                area.addEventListener('input', () => grow(area));
                wrap.append(label);
                if (def.kind === 'markdown') wrap.append(markdownTools(area, def));
                wrap.append(area);
                break;
            }
            case 'image':
                wrap.append(label);
                imageField(wrap, value);
                break;
            case 'items':
                wrap.append(h('div', { class: hideLabel ? 'visually-hidden' : 'bf-label', text: def.label }));
                itemsField(wrap, def, value);
                break;
            default: {
                // Links are checked on the server: type=url would refuse paths like /contact.
                const text = h('input', { type: 'text', inputmode: def.kind === 'url' ? 'url' : null, id, placeholder: def.placeholder, maxlength: def.max || null });
                text.value = value || '';
                wrap.append(label, text);
            }
        }

        if (def.hint) wrap.append(h('div', { class: 'hint', text: def.hint }));
        return wrap;
    }

    function markdownTools(area, def) {
        function wrapSelection(before, after, placeholder) {
            const start = area.selectionStart;
            const end = area.selectionEnd;
            const selected = area.value.slice(start, end) || placeholder;
            area.focus();
            area.setRangeText(before + selected + after, start, end, 'end');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function list() {
            const start = area.value.lastIndexOf('\n', area.selectionStart - 1) + 1;
            const end = area.selectionEnd;
            const lines = area.value.slice(start, end).split('\n').map(line => line.startsWith('- ') ? line : '- ' + line);
            area.focus();
            area.setRangeText(lines.join('\n'), start, end, 'end');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        }

        const tools = h('div', { class: 'bf-tools' },
            h('button', { type: 'button', class: 'bf-tool bf-bold', title: t.bold, 'aria-label': t.bold, text: 'B', onclick: () => wrapSelection('**', '**', t.bold) }),
            h('button', { type: 'button', class: 'bf-tool bf-italic', title: t.italic, 'aria-label': t.italic, text: 'I', onclick: () => wrapSelection('_', '_', t.italic) }),
            h('button', { type: 'button', class: 'bf-tool', title: t.link, text: t.link, onclick: () => wrapSelection('[', '](https://)', t.link_text) }),
            h('button', { type: 'button', class: 'bf-tool', title: t.list, text: '• ' + t.list, onclick: list }),
        );

        if (def.media !== false) {
            tools.append(h('button', {
                type: 'button', class: 'bf-tool', text: t.insert_image,
                onclick: () => window.zeemsPickMedia && window.zeemsPickMedia(item => {
                    const before = area.selectionStart > 0 ? '\n\n' : '';
                    area.focus();
                    area.setRangeText(before + item.markdown + '\n\n', area.selectionStart, area.selectionEnd, 'end');
                    area.dispatchEvent(new Event('input', { bubbles: true }));
                }),
            }));
        }

        tools.append(h('span', { class: 'bf-tools-hint', text: t.markdown_hint }));
        return tools;
    }

    function imageField(wrap, value) {
        const hidden = h('input', { type: 'hidden' });
        hidden.value = value || '';
        const img = h('img', { alt: '' });
        const empty = h('button', { type: 'button', class: 'bf-image-empty', onclick: pick },
            h('span', { class: 'bf-image-icon', 'aria-hidden': 'true', text: '▣' }), t.choose_image);
        const preview = h('div', { class: 'bf-image-preview' }, img, h('div', { class: 'bf-image-actions' },
            h('button', { type: 'button', class: 'btn btn-secondary btn-small', onclick: pick, text: t.replace_image }),
            h('button', { type: 'button', class: 'btn btn-secondary btn-small', onclick: () => { set('', ''); changed(); }, text: t.remove_image })));

        function set(src, alt) {
            hidden.value = src;
            empty.hidden = !!src;
            preview.hidden = !src;
            if (src) img.src = absolute(src);
            altHint(wrap.closest('.block'), src ? alt : null);
        }

        function pick() {
            window.zeemsPickMedia(item => {
                if (!item.image) return;
                set(item.path, item.alt || '');
                changed();
            });
        }

        wrap.append(hidden, empty, preview);
        empty.hidden = !!hidden.value;
        preview.hidden = !hidden.value;
        if (hidden.value) img.src = absolute(hidden.value);
    }

    /** Shows the library's alt text as the placeholder of an image block's own alt field. */
    function altHint(block, libraryAlt) {
        const alt = block && block.querySelector('[data-field="alt"] input');
        if (!alt) return;
        alt.placeholder = libraryAlt === null ? '' : (libraryAlt ? t.alt_from_library.replace(':alt', libraryAlt) : t.alt_missing);
    }

    function itemsField(wrap, def, value) {
        const items = h('div', { class: 'bf-items' });

        function item(data) {
            const el = h('div', { class: 'bf-item', 'data-scope': '' });
            el.append(
                h('div', { class: 'bf-item-fields' }, def.fields.map(f => field(f, data[f.name] !== undefined ? data[f.name] : emptyValue(f), def.label))),
                h('div', { class: 'bf-item-tools' },
                    iconButton('↑', t.move_up, () => moveSibling(el, -1, '.bf-item')),
                    iconButton('↓', t.move_down, () => moveSibling(el, 1, '.bf-item')),
                    iconButton('✕', t.remove, () => { el.remove(); changed(); })),
            );
            return el;
        }

        (value && value.length ? value : [{}]).forEach(data => items.append(item(data)));

        wrap.append(items, h('button', {
            type: 'button', class: 'btn btn-secondary btn-small', text: '+ ' + (def.add || t.add),
            onclick: () => {
                const el = item({});
                items.append(el);
                changed();
                el.querySelector('input, textarea').focus();
            },
        }));
    }

    function readFields(scope) {
        const data = {};
        scope.querySelectorAll('[data-field]').forEach(wrap => {
            if (wrap.parentElement.closest('[data-scope]') === scope) data[wrap.dataset.field] = readField(wrap);
        });
        return data;
    }

    function readField(wrap) {
        switch (wrap.dataset.kind) {
            case 'items':
                return [...wrap.querySelector('.bf-items').children].map(readFields);
            case 'checkbox':
                return wrap.querySelector('input').checked;
            default:
                return wrap.querySelector('input, textarea, select').value;
        }
    }

    // ----------------------------------------------------------------- blocks

    function block(data) {
        const type = types[data.type];
        const el = h('section', { class: 'block block-' + data.type, 'data-scope': '', 'data-type': data.type, 'data-id': data.id || uid() });

        if (!type) {
            // A block from a plugin that is not installed: kept as it is.
            el.dataset.raw = JSON.stringify(data.data || {});
            el.append(bar(el, { label: data.type, icon: '?' }, []), h('p', { class: 'muted block-body', text: t.unknown }));
            return el;
        }

        const values = Object.assign({}, type.defaults, data.data || {});
        const inline = [];
        const body = [];
        type.fields.forEach(f => (f.inline ? inline : body).push(field(f, values[f.name], type.label)));
        el.append(bar(el, type, inline));
        if (body.length) el.append(h('div', { class: 'block-body' }, body));

        if (type.type === 'image' && values.src) {
            const known = Object.prototype.hasOwnProperty.call(cfg.libraryAlt, values.src);
            altHint(el, known ? cfg.libraryAlt[values.src] : null);
        }

        return el;
    }

    function bar(el, type, inline) {
        const handle = h('span', { class: 'block-handle', title: t.drag, 'aria-hidden': 'true', draggable: 'true', text: '⠿' });

        return h('div', { class: 'block-bar' },
            handle,
            h('span', { class: 'block-type' }, h('span', { class: 'block-icon', 'aria-hidden': 'true', text: type.icon }), type.label),
            h('div', { class: 'block-inline' }, inline),
            h('div', { class: 'block-actions' },
                iconButton('↑', t.move_up, () => { closeMenu(); moveSibling(el, -1, '.block'); }),
                iconButton('↓', t.move_down, () => { closeMenu(); moveSibling(el, 1, '.block'); }),
                iconButton('⧉', t.duplicate, () => duplicate(el)),
                iconButton('+', t.add_below, () => openMenu(el)),
                iconButton('✕', t.remove, () => remove(el))),
        );
    }

    function blocks() {
        return [...list.querySelectorAll(':scope > .block')];
    }

    function serialize() {
        return blocks().map(el => ({
            id: el.dataset.id,
            type: el.dataset.type,
            data: el.dataset.raw ? JSON.parse(el.dataset.raw) : readFields(el),
        }));
    }

    function hasContent(data) {
        return Object.values(data).some(v => Array.isArray(v) ? v.some(hasContent) : (typeof v === 'string' && v.trim() !== ''));
    }

    function remove(el) {
        if (!el.dataset.raw && hasContent(readFields(el)) && !confirm(t.confirm_remove)) return;
        closeMenu();
        const next = el.nextElementSibling || el.previousElementSibling;
        el.remove();
        refresh();
        changed();
        if (next) next.querySelector('.block-btn').focus();
    }

    function duplicate(el) {
        closeMenu();
        const copy = block({ type: el.dataset.type, data: el.dataset.raw ? JSON.parse(el.dataset.raw) : readFields(el) });
        el.after(copy);
        copy.querySelectorAll('textarea').forEach(grow);
        changed();
    }

    function insert(type, after) {
        const el = block({ type, id: uid(), data: {} });
        after ? after.after(el) : list.append(el);
        closeMenu();
        refresh();
        el.querySelectorAll('textarea').forEach(grow);
        changed();
        const first = el.querySelector('.block-body input:not([type=hidden]), .block-body textarea, .bf-image-empty');
        (first || el.querySelector('.block-btn')).focus();
        el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        return el;
    }

    // ------------------------------------------------------------- block menu

    const menu = h('div', { class: 'block-menu', role: 'menu', 'aria-label': t.add_block },
        cfg.types.map(type => h('button', {
            type: 'button', role: 'menuitem', class: 'block-menu-item', 'data-type': type.type,
            onclick: () => insert(type.type, insertAfter),
        }, h('span', { class: 'block-icon', 'aria-hidden': 'true', text: type.icon }), h('span', { text: type.label }))));
    menu.hidden = true;
    let insertAfter = null;

    const addButton = h('button', { type: 'button', class: 'blocks-add', onclick: () => menu.hidden ? openMenu(null) : closeMenu() }, '+ ' + t.add_block);
    const emptyHint = h('p', { class: 'muted blocks-empty', text: t.empty });
    end.append(emptyHint, addButton);

    function openMenu(after) {
        insertAfter = after;
        after ? after.after(menu) : end.insertBefore(menu, addButton);
        menu.hidden = false;
        menu.querySelector('button').focus();
    }

    function closeMenu() {
        menu.hidden = true;
    let insertAfter = null;
    }

    menu.addEventListener('keydown', e => {
        const items = [...menu.querySelectorAll('button')];
        const i = items.indexOf(document.activeElement);
        if (e.key === 'Escape') { closeMenu(); addButton.focus(); }
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
        if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
    });

    document.addEventListener('click', e => {
        if (!menu.hidden && !menu.contains(e.target) && !e.target.closest('.block-btn, .blocks-add')) closeMenu();
    });

    function refresh() {
        emptyHint.hidden = blocks().length > 0;
    }

    // ---------------------------------------------------- keyboard and typing

    list.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type === 'checkbox') return;
        // Enter in a one-line field never sends the form. In a heading it
        // starts a text block below, as in a word processor.
        e.preventDefault();
        const el = e.target.closest('.block');
        if (el && el.dataset.type === 'heading' && types.text) insert('text', el);
    });

    form.addEventListener('input', e => { if (e.isTrusted) dirty = true; });
    form.addEventListener('change', () => { dirty = true; });

    // ---------------------------------------------------------- drag and drop

    let dragging = null;

    // Only the handle is draggable, so text in the fields can still be selected.
    list.addEventListener('dragstart', e => {
        const handle = e.target.closest && e.target.closest('.block-handle');
        if (!handle) return;
        dragging = handle.closest('.block');
        closeMenu();
        dragging.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragging.dataset.id);
        e.dataTransfer.setDragImage(dragging, 20, 20);
    });

    const editPane = root.querySelector('[data-blocks-pane=edit]');

    editPane.addEventListener('dragover', e => {
        if (!dragging) return;
        e.preventDefault();
        const over = e.target.closest('.block');
        if (over && over !== dragging) {
            const box = over.getBoundingClientRect();
            e.clientY < box.top + box.height / 2 ? over.before(dragging) : over.after(dragging);
        } else if (!over && end.contains(e.target)) {
            // Below the last block: move to the end.
            list.append(dragging);
        }
    });

    editPane.addEventListener('drop', e => { if (dragging) e.preventDefault(); });

    list.addEventListener('dragend', () => {
        if (!dragging) return;
        dragging.classList.remove('dragging');
        dragging = null;
        changed();
    });

    // --------------------------------------------------------------- preview

    const panes = root.querySelectorAll('[data-blocks-pane]');
    const tabs = root.querySelectorAll('[data-blocks-tab]');

    tabs.forEach(tab => tab.addEventListener('click', () => {
        const name = tab.dataset.blocksTab;
        tabs.forEach(other => other.setAttribute('aria-selected', String(other === tab)));
        panes.forEach(pane => { pane.hidden = pane.dataset.blocksPane !== name; });
        if (name === 'preview') {
            form.requestSubmit(previewSubmit);
        } else {
            list.querySelectorAll('textarea').forEach(grow);
        }
    }));

    root.querySelectorAll('[data-device]').forEach(button => button.addEventListener('click', () => {
        root.querySelectorAll('[data-device]').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
        root.querySelector('[data-device-frame]').classList.toggle('is-mobile', button.dataset.device === 'mobile');
    }));

    // ------------------------------------------------------------ the form

    form.addEventListener('submit', e => {
        input.value = JSON.stringify(serialize());
        if (e.submitter !== previewSubmit) dirty = false;
    });

    window.addEventListener('beforeunload', e => {
        if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });

    /** The start of the page's text, for the search result preview. */
    window.zeemsBlocksText = function () {
        const strip = s => String(s || '')
            .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
            .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
            .replace(/<[^>]+>/g, ' ')
            .replace(/^\s*(#+|>|-)\s/gm, ' ')
            .replace(/[*_`~]+/g, '');
        const text = serialize().map(b => {
            const d = b.data || {};
            switch (b.type) {
                case 'heading': return d.text;
                case 'text': return strip(d.markdown);
                case 'quote': return d.text;
                case 'image': return d.caption;
                case 'embed': return d.title;
                case 'faq': return (d.items || []).map(i => i.question + ' ' + strip(i.answer)).join(' ');
                default: return '';
            }
        }).join(' ').replace(/\s+/g, ' ').trim();
        return text.length > 160 ? text.slice(0, 160).replace(/\s+\S*$/, '') + '…' : text;
    };

    // ------------------------------------------------------------------ start

    cfg.blocks.forEach(data => list.append(block(data)));
    refresh();
    list.querySelectorAll('textarea').forEach(grow);
    form.dispatchEvent(new Event('input', { bubbles: true }));
})();
