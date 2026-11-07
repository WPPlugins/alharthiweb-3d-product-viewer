(() => {
    'use strict';
    const config = window.alh3dAdmin;
    if (!config) return;
    const $ = (id) => document.getElementById('alh3d-' + id),
        text = config.text,
        preview = document.querySelector('.alh3d-live-preview .alh3d-viewer');
    if (!$('form') || !preview) return;
    const uuid = () =>
        typeof crypto.randomUUID === 'function'
            ? crypto.randomUUID()
            : Array.from(crypto.getRandomValues(new Uint8Array(16)), (n) =>
                  n.toString(16).padStart(2, '0'),
              ).join('');
    let current = { ...config.demo, id: 0, title: text.sample },
        models = config.models,
        busy = false,
        operation = uuid(),
        capturePending = false;
    const message = (value, error = false) => {
        $('message').textContent = value;
        $('message').classList.toggle('is-error', error);
    };
    async function request(path, body, form = false) {
        const abort = new AbortController(),
            timeout = setTimeout(() => abort.abort(), 30000);
        try {
            const response = await fetch(config.api + path, {
                method: 'POST',
                credentials: 'same-origin',
                headers: form
                    ? { 'X-WP-Nonce': config.nonce }
                    : {
                          'X-WP-Nonce': config.nonce,
                          'Content-Type': 'application/json',
                      },
                body: form ? body : JSON.stringify(body),
                signal: abort.signal,
            });
            const result = await response.json();
            if (!response.ok) throw Error(result.message || text.error);
            return result;
        } finally {
            clearTimeout(timeout);
        }
    }
    function applyPreview() {
        preview.dispatchEvent(new Event('alh3d:refresh'));
        preview.dataset.alh3d = JSON.stringify({
            src: current.url,
            angle: current.angle,
            elevation: current.elevation,
            rotate: current.rotate,
        });
        preview.setAttribute('aria-label', current.title);
        preview.style.setProperty('--alh3d-background', current.background);
        preview.style.setProperty('--alh3d-height', current.height + 'px');
        const image = preview.querySelector('.alh3d-poster');
        const hasCover =
            !!current.posterUrl &&
            !current.posterUrl.includes('model-placeholder.png');
        if (hasCover) image.src = current.posterUrl;
        else image.removeAttribute('src');
        image.hidden = !hasCover;
        preview.querySelector('.alh3d-cover-fallback').hidden = hasCover;
        image.alt = current.title;
    }
    function fill(record) {
        current = { ...record };
        operation = uuid();
        capturePending = false;
        $('title').value = current.title;
        $('background').value = current.background;
        $('height').value = current.height;
        $('rotate').checked = current.rotate;
        $('form').dispatchEvent(
            new CustomEvent('alh3d:fill', { detail: current }),
        );
        $('editor-title').textContent = current.id ? current.title : text.new;
        $('shortcode').value = `[alharthi_3d id="${current.id || 'demo'}"]`;
        $('poster-name').textContent = current.poster
            ? '#' + current.poster
            : '';
        message('');
        applyPreview();
    }
    function read() {
        current.title = $('title').value;
        current.background = $('background').value;
        current.height = Number($('height').value);
        current.rotate = $('rotate').checked;
        $('form').dispatchEvent(
            new CustomEvent('alh3d:read', { detail: current }),
        );
    }
    function cards() {
        const container = $('models');
        container.replaceChildren();
        if (!models.length) {
            const p = document.createElement('p');
            p.textContent = text.empty;
            container.append(p);
            return;
        }
        for (const model of models) {
            const card = document.createElement('article');
            card.className = 'alh3d-model-card';
            const image = document.createElement('img');
            image.src = model.posterUrl;
            image.alt = '';
            image.loading = 'lazy';
            const title = document.createElement('h3');
            title.textContent = model.title;
            const code = document.createElement('code');
            code.textContent = `[alharthi_3d id="${model.id}"]`;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button';
            button.textContent = text.edit;
            button.addEventListener('click', () => {
                fill(model);
                $('title').focus();
                document
                    .querySelector('.alh3d-workbench')
                    .scrollIntoView({ block: 'start', behavior: 'smooth' });
            });
            card.append(image, title, code, button);
            container.append(card);
        }
    }
    $('sample').addEventListener('click', () =>
        fill({ ...config.demo, id: 0, title: text.sample }),
    );
    $('new').addEventListener('click', () =>
        fill({ ...config.demo, id: 0, title: text.sample }),
    );
    $('form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        $('save').disabled = true;
        message(text.saving);
        read();
        try {
            const saved = await request('models', { ...current, operation });
            const index = models.findIndex((x) => x.id === saved.id);
            if (index === -1) models.unshift(saved);
            else models[index] = saved;
            fill(saved);
            cards();
            message(text.saved);
        } catch (error) {
            message(error.message || text.error, true);
        } finally {
            busy = false;
            $('save').disabled = false;
        }
    });
    $('upload-button').addEventListener('click', () => $('upload').click());
    $('upload').addEventListener('change', async () => {
        const file = $('upload').files[0];
        if (!file || busy) return;
        if (!/\.(glb|gltf|zip)$/i.test(file.name)) {
            message(text.format, true);
            return;
        }
        if (file.size > 20 * 1024 * 1024) {
            message(text.large, true);
            return;
        }
        busy = true;
        $('save').disabled = true;
        message(text.uploading);
        try {
            const body = new FormData();
            body.append('model', file);
            const result = await request('upload', body, true);
            current = {
                ...current,
                source: 'upload',
                attachment: result.id,
                url: result.url,
            };
            current.title = file.name.replace(/\.(glb|gltf|zip)$/i, '');
            $('title').value = current.title;
            if (!current.poster) {
                current.posterUrl = config.demo.posterUrl.replace(
                    /[^/]+$/,
                    'model-placeholder.png',
                );
            }
            applyPreview();
            message(text.uploaded);
            capturePending = !current.poster;
            preview.querySelector('.alh3d-open').click();
        } catch (error) {
            message(error.message || text.error, true);
        } finally {
            busy = false;
            $('save').disabled = false;
            $('upload').value = '';
        }
    });
    for (const id of ['background', 'height', 'rotate'])
        $(id).addEventListener('change', () => {
            read();
            applyPreview();
        });
    $('poster').addEventListener('click', () => {
        const frame = wp.media({
            title: text.poster,
            button: { text: text.usePoster },
            library: { type: ['image/jpeg', 'image/png', 'image/webp'] },
            multiple: false,
        });
        frame.on('select', () => {
            const image = frame.state().get('selection').first().toJSON();
            current.poster = image.id;
            current.posterUrl = image.sizes?.large?.url || image.url;
            $('poster-name').textContent = image.filename || image.title;
            applyPreview();
        });
        frame.open();
    });
    async function capture() {
        const model = preview.querySelector('model-viewer');
        if (!model?.loaded) {
            capturePending = true;
            preview.querySelector('.alh3d-open').click();
            message(text.capture);
            return;
        }
        if (busy) return;
        busy = true;
        $('save').disabled = true;
        $('capture').disabled = true;
        message(text.capture);
        const source = current.url;
        try {
            const blob = await model.toBlob({
                mimeType: 'image/png',
                idealAspect: true,
            });
            if (!blob) throw Error(text.captureFailed);
            const body = new FormData();
            body.append('poster', blob, 'model-cover.png');
            const result = await request('poster', body, true);
            if (current.url !== source) return;
            current.poster = result.id;
            current.posterUrl = result.url;
            preview.querySelector('.alh3d-poster').src = result.url;
            preview.querySelector('.alh3d-cover-fallback').hidden = true;
            $('poster-name').textContent = text.captured;
            message(text.captured);
        } catch {
            message(text.captureFailed, true);
        } finally {
            busy = false;
            $('save').disabled = false;
            $('capture').disabled = false;
        }
    }
    preview.addEventListener('alh3d:loaded', () => {
        if (capturePending) {
            capturePending = false;
            capture();
        }
    });
    $('capture').addEventListener('click', capture);
    $('copy').addEventListener('click', async () => {
        const input = $('shortcode');
        try {
            await navigator.clipboard.writeText(input.value);
            message(text.copied);
        } catch {
            input.focus();
            input.select();
            input.setSelectionRange(0, input.value.length);
            message(text.manual);
        }
    });
    let libraryPage = 1;
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'button';
    more.textContent = text.more;
    more.hidden = config.pages <= 1;
    $('models').after(more);
    more.addEventListener('click', async () => {
        more.disabled = true;
        try {
            const response = await fetch(
                config.api +
                    'models' +
                    (config.api.includes('?') ? '&' : '?') +
                    'page=' +
                    (libraryPage + 1),
                { headers: { 'X-WP-Nonce': config.nonce } },
            );
            const result = await response.json();
            if (!response.ok) throw Error(text.error);
            libraryPage++;
            for (const item of result.models)
                if (!models.some((x) => x.id === item.id)) models.push(item);
            cards();
            more.hidden = libraryPage >= result.pages;
        } catch {
            message(text.error, true);
        } finally {
            more.disabled = false;
        }
    });
    $('form').addEventListener('alh3d:change', () => {
        read();
        applyPreview();
    });
    cards();
})();
