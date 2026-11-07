/* On-demand local engine. Shared across all viewers; no model is fetched before interaction. */
(() => {
    'use strict';
    const labels = window.alh3dViewer;
    if (!labels || window.alh3dBooted) return;
    window.alh3dBooted = true;
    let enginePromise,
        engineAttempts = 0;
    const loadEngine = () => {
        if (customElements.get('model-viewer')) return Promise.resolve();
        if (!enginePromise)
            enginePromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.type = 'module';
                script.src =
                    labels.engine +
                    (engineAttempts++ ? '?alh3d-retry=' + Date.now() : '');
                script.dataset.alh3dEngine = 'true';
                const timeout = setTimeout(() => {
                    script.remove();
                    enginePromise = null;
                    reject(new Error('timeout'));
                }, 20000);
                script.onload = () => {
                    clearTimeout(timeout);
                    customElements.whenDefined('model-viewer').then(resolve);
                };
                script.onerror = () => {
                    clearTimeout(timeout);
                    script.remove();
                    enginePromise = null;
                    reject(new Error('engine'));
                };
                document.head.append(script);
            });
        return enginePromise;
    };
    const webgl = () => {
        try {
            const canvas = document.createElement('canvas');
            const context =
                canvas.getContext('webgl2') || canvas.getContext('webgl');
            if (!context) return false;
            context.getExtension('WEBGL_lose_context')?.loseContext();
            return true;
        } catch {
            return false;
        }
    };
    function setup(root) {
        if (root.dataset.alh3dReady) return;
        root.dataset.alh3dReady = 'true';
        const open = root.querySelector('.alh3d-open'),
            poster = root.querySelector('.alh3d-poster'),
            mount = root.querySelector('.alh3d-mount'),
            status = root.querySelector('.alh3d-status'),
            controls = root.querySelector('.alh3d-controls');
        if (!open || !mount) return;
        let model,
            timer,
            generation = 0,
            state = 'poster',
            initialOrbit,
            retries = 0;
        const config = () => JSON.parse(root.dataset.alh3d);
        const reset = () => {
            if (model) {
                model.cameraOrbit = initialOrbit;
                model.jumpCameraToGoal();
            }
        };
        function close(focus = false) {
            generation++;
            clearTimeout(timer);
            model?.remove();
            model = null;
            mount.replaceChildren();
            state = 'poster';
            root.classList.remove('is-loading', 'is-active');
            poster.hidden = !poster.getAttribute('src');
            const fallback = root.querySelector('.alh3d-cover-fallback');
            if (fallback) fallback.hidden = !!poster.getAttribute('src');
            controls.hidden = true;
            open.hidden = false;
            open.disabled = false;
            open.textContent = labels.open;
            if (focus) open.focus();
        }
        function fail(message) {
            close();
            state = 'error';
            retries++;
            status.textContent = message;
            open.textContent = labels.retry;
        }
        async function start() {
            if (state === 'loading' || state === 'ready') return;
            if (!webgl()) {
                fail(labels.unsupported);
                return;
            }
            const data = config();
            if (!data.src) {
                fail(labels.failed);
                return;
            }
            state = 'loading';
            const token = ++generation;
            open.disabled = true;
            root.classList.add('is-loading');
            status.textContent = labels.loading;
            timer = setTimeout(() => {
                if (token === generation) fail(labels.failed);
            }, 25000);
            try {
                await loadEngine();
                if (token !== generation) return;
                model = document.createElement('model-viewer');
                model.setAttribute('camera-controls', '');
                model.setAttribute('touch-action', 'pan-y');
                model.setAttribute('disable-pan', '');
                model.setAttribute('interaction-prompt', 'none');
                model.setAttribute('shadow-intensity', '0.7');
                model.setAttribute(
                    'alt',
                    root.getAttribute('aria-label') || labels.label,
                );
                initialOrbit = `${Number(data.angle) || 0}deg ${Number(data.elevation) || 70}deg auto`;
                model.setAttribute('camera-orbit', initialOrbit);
                model.setAttribute('min-camera-orbit', 'auto 10deg 40%');
                model.setAttribute('max-camera-orbit', 'auto 170deg 180%');
                if (
                    data.rotate &&
                    !matchMedia('(prefers-reduced-motion: reduce)').matches
                )
                    model.setAttribute('auto-rotate', '');
                model.addEventListener(
                    'load',
                    () => {
                        if (token !== generation) return;
                        clearTimeout(timer);
                        state = 'ready';
                        root.classList.remove('is-loading');
                        root.classList.add('is-active');
                        poster.hidden = true;
                        const fallback = root.querySelector(
                            '.alh3d-cover-fallback',
                        );
                        if (fallback) fallback.hidden = true;
                        open.hidden = true;
                        open.disabled = false;
                        controls.hidden = false;
                        status.textContent = labels.ready;
                        root.dispatchEvent(
                            new CustomEvent('alh3d:loaded', { detail: model }),
                        );
                    },
                    { once: true },
                );
                model.addEventListener(
                    'error',
                    () => {
                        if (token === generation) fail(labels.failed);
                    },
                    { once: true },
                );
                model.addEventListener(
                    'webglcontextlost',
                    () => fail(labels.unsupported),
                    { once: true },
                );
                const source = new URL(data.src, location.href);
                if (retries)
                    source.searchParams.set(
                        'alh3d-retry',
                        String(Date.now()) + '-' + retries,
                    );
                model.setAttribute('src', source.href);
                mount.replaceChildren(model);
            } catch {
                if (token === generation) fail(labels.failed);
            }
        }
        open.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            start();
        });
        root.querySelector('.alh3d-close').addEventListener('click', () => {
            close(true);
            status.textContent = labels.open;
        });
        root.querySelector('.alh3d-reset').addEventListener('click', reset);
        root.querySelectorAll('[data-alh3d-zoom]').forEach((button) =>
            button.addEventListener('click', () => {
                if (!model) return;
                const orbit = model.getCameraOrbit();
                model.cameraOrbit = `${orbit.theta}rad ${orbit.phi}rad ${orbit.radius * (button.dataset.alh3dZoom === 'in' ? 0.8 : 1.25)}m`;
            }),
        );
        root.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close(true);
        });
        root.addEventListener('alh3d:refresh', () => close());
        // A gallery's zoom/lightbox handlers should never claim the interactive viewer.
        for (const event of ['click', 'dblclick', 'pointerdown', 'touchstart'])
            root.addEventListener(event, (e) => e.stopPropagation());
        const visibility = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (model) {
                        if (!entry.isIntersecting || document.hidden)
                            model.removeAttribute('auto-rotate');
                        else if (
                            config().rotate &&
                            !matchMedia('(prefers-reduced-motion: reduce)')
                                .matches
                        )
                            model.setAttribute('auto-rotate', '');
                    }
                }
            },
            { threshold: 0.05 },
        );
        visibility.observe(root);

        document.addEventListener('visibilitychange', () => {
            if (!model) return;
            if (document.hidden) model.removeAttribute('auto-rotate');
            else if (
                config().rotate &&
                !matchMedia('(prefers-reduced-motion: reduce)').matches &&
                root.getBoundingClientRect().bottom > 0 &&
                root.getBoundingClientRect().top < innerHeight
            )
                model.setAttribute('auto-rotate', '');
        });
    }
    const boot = () =>
        document.querySelectorAll('.alh3d-viewer').forEach(setup);
    if (document.readyState === 'loading')
        document.addEventListener('DOMContentLoaded', boot);
    else boot();
    window.alh3dInitialize = boot;
    new MutationObserver(boot).observe(document.documentElement, {
        childList: true,
        subtree: true,
    });
})();
