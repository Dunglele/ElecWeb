import { showToast } from './toast.js';

const ADMIN_COLLAPSE_KEY = 'elecweb_admin_sidebar_collapsed';

export function initUiControls(root = document) {
    const ac = new AbortController();

    // Restore admin sidebar desktop collapse state
    const adminShell = document.querySelector('[data-admin-shell]');
    if (adminShell) {
        try {
            const saved = localStorage.getItem(ADMIN_COLLAPSE_KEY);
            if (saved === 'true') {
                adminShell.setAttribute('data-sidebar-collapsed', 'true');
            }
        } catch {
            // Ignore storage errors
        }
    }

    // Delegated click handlers
    root.addEventListener(
        'click',
        async (event) => {
            // 1. Copy 1-click (MPN / SKU / Order Code)
            const copyBtn = event.target.closest('[data-copy]');
            if (copyBtn) {
                event.preventDefault();
                const value = copyBtn.getAttribute('data-copy') || '';
                if (!value) return;
                try {
                    await navigator.clipboard.writeText(value);
                    showToast({
                        type: 'success',
                        title: copyBtn.dataset.copiedLabel || 'Đã sao chép',
                        message: value,
                        duration: 2500,
                    });
                } catch {
                    showToast({
                        type: 'warning',
                        title: 'Clipboard',
                        message: value,
                    });
                }
                return;
            }

            // 2. Password show/hide toggle
            const pwBtn = event.target.closest('[data-password-toggle]');
            if (pwBtn) {
                event.preventDefault();
                const inputId = pwBtn.getAttribute('data-password-toggle');
                const input = inputId ? document.getElementById(inputId) : null;
                if (!input) return;
                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                pwBtn.setAttribute('aria-pressed', String(isHidden));
                const showIcon = pwBtn.querySelector('[data-eye-show]');
                const hideIcon = pwBtn.querySelector('[data-eye-hide]');
                showIcon?.classList.toggle('hidden', isHidden);
                hideIcon?.classList.toggle('hidden', !isHidden);
                return;
            }

            // 3. Accordion toggle (Checkout summary on mobile, FAQ)
            const accTrigger = event.target.closest('[data-accordion-trigger]');
            if (accTrigger) {
                event.preventDefault();
                const targetId = accTrigger.getAttribute('aria-controls');
                const panel = targetId ? document.getElementById(targetId) : null;
                if (!panel) return;
                const expanded = accTrigger.getAttribute('aria-expanded') === 'true';
                accTrigger.setAttribute('aria-expanded', String(!expanded));
                panel.classList.toggle('hidden', expanded);
                const chevron = accTrigger.querySelector('[data-accordion-chevron]');
                chevron?.classList.toggle('rotate-180', !expanded);
                return;
            }

            // 4. Admin sidebar collapse toggle (Desktop)
            const collapseBtn = event.target.closest('[data-admin-sidebar-toggle]');
            if (collapseBtn && adminShell) {
                event.preventDefault();
                const next = adminShell.getAttribute('data-sidebar-collapsed') !== 'true';
                adminShell.setAttribute('data-sidebar-collapsed', String(next));
                collapseBtn.setAttribute('aria-expanded', String(!next));
                try {
                    localStorage.setItem(ADMIN_COLLAPSE_KEY, String(next));
                } catch {
                    // Ignore storage errors
                }
            }
        },
        { signal: ac.signal }
    );

    // 5. Double-click prevention + spinner for forms with [data-submit-lock]
    root.addEventListener(
        'submit',
        (event) => {
            const form = event.target.closest?.('form[data-submit-lock]');
            if (!form) return;

            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = 'true';
            form.querySelectorAll('button[type="submit"]').forEach((btn) => {
                btn.disabled = true;
                btn.setAttribute('aria-busy', 'true');
                const spinner = btn.querySelector('[data-btn-spinner]');
                spinner?.classList.remove('hidden');
            });
        },
        { signal: ac.signal }
    );

    // 6. Interactive PDP Tier Pricing highlight & line total (runs immediately on init + on input + on VAT change)
    const syncBuyBoxTier = (qtyInput) => {
        const buyBox = qtyInput?.closest?.('[data-pdp-buybox]');
        if (!buyBox) return;

        const minAttr = Math.max(1, parseInt(qtyInput.min || '1', 10) || 1);
        const qty = Math.max(minAttr, parseInt(qtyInput.value, 10) || minAttr);
        const rows = Array.from(buyBox.querySelectorAll('[data-tier-min]'));
        let matchedRow = rows[0] || null;
        let highestMin = -1;

        rows.forEach((row) => {
            const min = parseInt(row.dataset.tierMin || '1', 10);
            if (qty >= min && min >= highestMin) {
                highestMin = min;
                matchedRow = row;
            }
        });

        rows.forEach((row) => {
            const active = row === matchedRow;
            row.classList.toggle('bg-[#EBF3FA]', active);
            row.classList.toggle('font-semibold', active);
            row.classList.toggle('text-[#004A85]', active);
        });

        const unitPriceEl = buyBox.querySelector('[data-tier-selected-price]');
        const extTotalEl = buyBox.querySelector('[data-tier-ext-total]');
        if (matchedRow) {
            const unitExcl = Number(matchedRow.dataset.tierPriceExcl || 0);
            const rate = Number(buyBox.dataset.vatRate ?? 0.1);
            const isIncl = document.documentElement.dataset.vatMode === 'incl';
            const mult = isIncl ? 1 + rate : 1;

            if (unitPriceEl) {
                unitPriceEl.dataset.priceExcl = String(unitExcl);
                unitPriceEl.textContent = `${Math.round(unitExcl * mult).toLocaleString('vi-VN')} ₫`;
            }
            if (extTotalEl) {
                const extExcl = unitExcl * qty;
                extTotalEl.dataset.priceExcl = String(extExcl);
                extTotalEl.textContent = `${Math.round(extExcl * mult).toLocaleString('vi-VN')} ₫`;
            }
        }
    };

    const syncAllBuyBoxes = () => {
        root.querySelectorAll('[data-tier-qty-input]').forEach(syncBuyBoxTier);
    };

    syncAllBuyBoxes();

    root.addEventListener(
        'input',
        (event) => {
            const qtyInput = event.target.closest?.('[data-tier-qty-input]');
            if (qtyInput) syncBuyBoxTier(qtyInput);
        },
        { signal: ac.signal }
    );

    window.addEventListener('elecweb:prefs-changed', syncAllBuyBoxes, { signal: ac.signal });

    return () => ac.abort();
}
