/**
 * Header Mega-Menu Controller
 * - Keeps initial <header> DOM lean (< 350 nodes) by rendering Level 1-2 statically
 *   and lazy-mounting Level 3 sub-items on hover/focus from a JSON data block or endpoint.
 * - Safe DOM construction with textContent only.
 */
export function initMegaMenu(root = document) {
    const ac = new AbortController();
    const inflight = new Map();

    root.querySelectorAll('[data-mega-menu]').forEach((menuRoot) => {
        const trigger = menuRoot.querySelector('[data-mega-trigger]');
        const panel = menuRoot.querySelector('[data-mega-panel]');
        const detailPane = menuRoot.querySelector('[data-mega-detail]');
        const detailTitle = menuRoot.querySelector('[data-mega-detail-title]');
        const detailList = menuRoot.querySelector('[data-mega-detail-list]');
        const jsonEl = menuRoot.querySelector('script[data-mega-subcategories]');
        if (!trigger || !panel) return;

        let localMap = {};
        if (jsonEl) {
            try {
                localMap = JSON.parse(jsonEl.textContent || '{}');
            } catch {
                localMap = {};
            }
        }

        const loadedCache = new Map();

        const setOpen = (open) => {
            panel.classList.toggle('hidden', !open);
            trigger.setAttribute('aria-expanded', String(open));
        };

        const renderSubItems = (categoryTitle, items) => {
            if (!detailPane || !detailList) return;
            if (detailTitle) detailTitle.textContent = String(categoryTitle || '');
            while (detailList.firstChild) detailList.removeChild(detailList.firstChild);

            if (!Array.isArray(items) || items.length === 0) {
                const empty = document.createElement('li');
                empty.className = 'text-[13px] text-[#4A5568]';
                empty.textContent = '—';
                detailList.appendChild(empty);
                return;
            }

            items.forEach((item) => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = typeof item.url === 'string' && item.url.startsWith('/') ? item.url : '#';
                a.className = 'flex items-center justify-between rounded-[2px] px-2 py-1.5 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] hover:text-[#004A85]';

                const label = document.createElement('span');
                label.textContent = String(item.name || '');
                a.appendChild(label);

                if (item.count !== undefined) {
                    const count = document.createElement('span');
                    count.className = 'ew-mono text-[11.5px] text-[#4A5568]';
                    count.textContent = String(item.count);
                    a.appendChild(count);
                }
                li.appendChild(a);
                detailList.appendChild(li);
            });
        };

        const loadLevel3 = async (itemEl) => {
            const slug = itemEl.dataset.megaCategory;
            const title = itemEl.dataset.megaTitle || itemEl.textContent.trim();
            const endpoint = itemEl.dataset.megaEndpoint || '';
            if (!slug) return;

            menuRoot.querySelectorAll('[data-mega-category]').forEach((el) => {
                const active = el === itemEl;
                el.classList.toggle('bg-[#EBF3FA]', active);
                el.classList.toggle('text-[#004A85]', active);
                el.classList.toggle('font-semibold', active);
            });

            if (loadedCache.has(slug)) {
                renderSubItems(title, loadedCache.get(slug));
                return;
            }

            if (endpoint) {
                if (inflight.has(slug)) inflight.get(slug).abort();
                const reqAc = new AbortController();
                inflight.set(slug, reqAc);
                try {
                    const res = await fetch(endpoint, {
                        headers: { Accept: 'application/json' },
                        signal: reqAc.signal,
                    });
                    if (res.ok) {
                        const data = await res.json();
                        const items = Array.isArray(data) ? data : data.items || [];
                        loadedCache.set(slug, items);
                        renderSubItems(title, items);
                        return;
                    }
                } catch (err) {
                    if (err?.name === 'AbortError') return;
                }
            }

            const items = localMap[slug] || [];
            loadedCache.set(slug, items);
            renderSubItems(title, items);
        };

        trigger.addEventListener(
            'click',
            (event) => {
                event.preventDefault();
                const willOpen = panel.classList.contains('hidden');
                setOpen(willOpen);
                if (willOpen) {
                    const firstCat = panel.querySelector('[data-mega-category]');
                    if (firstCat) loadLevel3(firstCat);
                }
            },
            { signal: ac.signal }
        );

        panel.addEventListener(
            'mouseenter',
            (event) => {
                const catEl = event.target.closest?.('[data-mega-category]');
                if (catEl) loadLevel3(catEl);
            },
            { capture: true, signal: ac.signal }
        );

        panel.addEventListener(
            'focusin',
            (event) => {
                const catEl = event.target.closest?.('[data-mega-category]');
                if (catEl) loadLevel3(catEl);
            },
            { signal: ac.signal }
        );

        menuRoot.addEventListener(
            'keydown',
            (event) => {
                if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
                    event.preventDefault();
                    setOpen(false);
                    trigger.focus();
                }
            },
            { signal: ac.signal }
        );

        document.addEventListener(
            'click',
            (event) => {
                if (!menuRoot.contains(event.target) && !panel.classList.contains('hidden')) {
                    setOpen(false);
                }
            },
            { signal: ac.signal }
        );
    });

    return () => {
        ac.abort();
        inflight.forEach((ctrl) => ctrl.abort());
        inflight.clear();
    };
}
