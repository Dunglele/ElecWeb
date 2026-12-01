import { showToast } from './toast.js';

/**
 * Storefront Catalog & PDP Interactions:
 * - Compare selection tray (2..5 products -> GET /compare?ids[]=...)
 * - Per-box parametric filter quick search
 * - Auto-submit selects (sort / page_size)
 * - PDP media gallery tab switcher (image vs pinout)
 */
export function initCatalog(root = document) {
    const ac = new AbortController();

    // 1. Compare selection tray (2..5 items)
    const compareTray = root.querySelector('[data-compare-tray]');
    if (compareTray) {
        const countEl = compareTray.querySelector('[data-compare-count]');
        const submitBtn = compareTray.querySelector('[data-compare-submit]');
        const clearBtn = compareTray.querySelector('[data-compare-clear]');
        const idsContainer = compareTray.querySelector('[data-compare-ids]');
        const maxItems = Number(compareTray.dataset.compareMax || 5);
        const minItems = Number(compareTray.dataset.compareMin || 2);

        const selectedIds = new Set();

        const syncCompareUI = () => {
            // Sync duplicate checkboxes (desktop table + mobile cards) for same product id
            root.querySelectorAll('[data-compare-checkbox]').forEach((cb) => {
                cb.checked = selectedIds.has(cb.value);
            });

            const count = selectedIds.size;
            if (countEl) countEl.textContent = String(count);

            compareTray.classList.toggle('hidden', count === 0);

            if (submitBtn) {
                const canCompare = count >= minItems && count <= maxItems;
                submitBtn.disabled = !canCompare;
            }

            if (idsContainer) {
                while (idsContainer.firstChild) idsContainer.removeChild(idsContainer.firstChild);
                selectedIds.forEach((id) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = id;
                    idsContainer.appendChild(input);
                });
            }
        };

        root.addEventListener(
            'change',
            (event) => {
                const cb = event.target.closest?.('[data-compare-checkbox]');
                if (!cb) return;

                const val = String(cb.value || '').trim();
                if (!val) return;

                if (cb.checked) {
                    if (selectedIds.size >= maxItems && !selectedIds.has(val)) {
                        cb.checked = false;
                        showToast({
                            type: 'warning',
                            title: 'So sánh linh kiện',
                            message: `Chỉ có thể so sánh tối đa ${maxItems} mã linh kiện cùng lúc.`,
                        });
                        return;
                    }
                    selectedIds.add(val);
                } else {
                    selectedIds.delete(val);
                }
                syncCompareUI();
            },
            { signal: ac.signal }
        );

        if (clearBtn) {
            clearBtn.addEventListener(
                'click',
                (event) => {
                    event.preventDefault();
                    selectedIds.clear();
                    syncCompareUI();
                },
                { signal: ac.signal }
            );
        }

        // Hydrate any pre-checked checkboxes
        root.querySelectorAll('[data-compare-checkbox]:checked').forEach((cb) => {
            if (selectedIds.size < maxItems && cb.value) {
                selectedIds.add(String(cb.value));
            }
        });
        syncCompareUI();
    }

    // 2. Parametric filter box quick search (client-side option filter)
    root.addEventListener(
        'input',
        (event) => {
            const searchInput = event.target.closest?.('[data-filter-search]');
            if (!searchInput) return;

            const box = searchInput.closest('[data-filter-box]');
            if (!box) return;

            const term = searchInput.value.trim().toLowerCase();
            box.querySelectorAll('[data-filter-option]').forEach((opt) => {
                const text = (opt.dataset.filterOption || opt.textContent || '').toLowerCase();
                opt.classList.toggle('hidden', term !== '' && !text.includes(term));
            });
        },
        { signal: ac.signal }
    );

    // 3. Auto-submit GET selects (sort, page_size)
    root.addEventListener(
        'change',
        (event) => {
            const sel = event.target.closest?.('[data-auto-submit]');
            if (!sel) return;
            const formId = sel.getAttribute('form');
            const form = formId ? document.getElementById(formId) : sel.closest('form');
            if (form) {
                form.requestSubmit ? form.requestSubmit() : form.submit();
            }
        },
        { signal: ac.signal }
    );

    // 4. PDP media tab switcher (product image vs pinout diagram)
    root.addEventListener(
        'click',
        (event) => {
            const tab = event.target.closest?.('[data-pdp-media-tab]');
            if (!tab) return;
            event.preventDefault();

            const gallery = tab.closest('[data-pdp-gallery]');
            if (!gallery) return;

            const target = tab.dataset.pdpMediaTab;
            gallery.querySelectorAll('[data-pdp-media-tab]').forEach((btn) => {
                const active = btn === tab;
                btn.setAttribute('aria-selected', String(active));
                btn.classList.toggle('border-[#004A85]', active);
                btn.classList.toggle('bg-[#EBF3FA]', active);
                btn.classList.toggle('text-[#004A85]', active);
                btn.classList.toggle('border-[#D0D7DE]', !active);
                btn.classList.toggle('bg-white', !active);
                btn.classList.toggle('text-[#4A5568]', !active);
            });

            gallery.querySelectorAll('[data-pdp-media-panel]').forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.pdpMediaPanel !== target);
            });
        },
        { signal: ac.signal }
    );

    return () => ac.abort();
}
