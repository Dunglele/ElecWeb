import { showToast } from './toast.js';

const COOKIE_MAX_AGE = 60 * 60 * 24 * 180; // 180 days

function safeCookieGet(name) {
    try {
        const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
        return match ? decodeURIComponent(match[1]) : null;
    } catch {
        return null;
    }
}

function safeCookieSet(name, value) {
    try {
        document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${COOKIE_MAX_AGE}; SameSite=Lax`;
    } catch {
        // Ignore restricted cookie environments
    }
}

function safeStorageGet(key) {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function safeStorageSet(key, value) {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Ignore private browsing / quota / disabled storage errors
    }
}

export function getPrefs() {
    const html = document.documentElement;
    const vat = safeCookieGet('elecweb_vat') || safeStorageGet('elecweb_vat') || html.dataset.vatMode || 'excl';
    const locale = safeCookieGet('elecweb_locale') || safeStorageGet('elecweb_locale') || html.lang || 'vi';
    const currency = 'VND'; // GBP locked until official exchange rate source is configured
    return {
        vat: vat === 'incl' ? 'incl' : 'excl',
        locale: locale === 'en' ? 'en' : 'vi',
        currency,
    };
}

function formatVnd(amount) {
    const rounded = Math.round(Number(amount) || 0);
    return `${rounded.toLocaleString('vi-VN')} ₫`;
}

export function applyVatToPrices(root = document, vatMode = getPrefs().vat) {
    const scope = root || document;
    scope.querySelectorAll('[data-price-excl]').forEach((el) => {
        const excl = Number(el.dataset.priceExcl);
        if (Number.isNaN(excl)) return;
        const rate = Number(el.dataset.vatRate ?? 0.1);
        const finalPrice = vatMode === 'incl' ? excl * (1 + rate) : excl;
        el.textContent = formatVnd(finalPrice);

        const suffixTarget = el.dataset.vatSuffixTarget
            ? document.getElementById(el.dataset.vatSuffixTarget)
            : null;
        if (suffixTarget) {
            suffixTarget.textContent = vatMode === 'incl'
                ? (suffixTarget.dataset.labelIncl || 'Có VAT')
                : (suffixTarget.dataset.labelExcl || 'Chưa VAT');
        }
    });

    document.querySelectorAll('[data-vat-indicator]').forEach((badge) => {
        badge.textContent = vatMode === 'incl'
            ? (badge.dataset.labelIncl || 'Có VAT')
            : (badge.dataset.labelExcl || 'Chưa VAT');
    });
}

function syncControlsUI(prefs) {
    document.documentElement.dataset.vatMode = prefs.vat;

    document.querySelectorAll('[data-pref-vat]').forEach((btn) => {
        const isSelected = btn.dataset.prefVat === prefs.vat;
        btn.setAttribute('aria-pressed', String(isSelected));
        btn.classList.toggle('bg-white', isSelected);
        btn.classList.toggle('text-[#003366]', isSelected);
        btn.classList.toggle('font-semibold', isSelected);
        btn.classList.toggle('text-white/85', !isSelected);
    });

    document.querySelectorAll('[data-pref-locale]').forEach((btn) => {
        const isSelected = btn.dataset.prefLocale === prefs.locale;
        btn.setAttribute('aria-pressed', String(isSelected));
        btn.classList.toggle('underline', isSelected);
        btn.classList.toggle('font-semibold', isSelected);
        btn.classList.toggle('text-white', isSelected);
        btn.classList.toggle('text-white/75', !isSelected);
    });
}

async function syncServerPreference(endpoint, payload) {
    if (!endpoint) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    try {
        await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body: JSON.stringify(payload),
            credentials: 'same-origin',
        });
    } catch {
        // Silent fallback: client cookie/storage still holds preference until backend wires endpoint
    }
}

export function setVatMode(mode, endpoint = null) {
    const next = mode === 'incl' ? 'incl' : 'excl';
    safeCookieSet('elecweb_vat', next);
    safeStorageSet('elecweb_vat', next);
    const prefs = getPrefs();
    syncControlsUI(prefs);
    applyVatToPrices(document, next);
    syncServerPreference(endpoint, { vat_mode: next });
    window.dispatchEvent(new CustomEvent('elecweb:prefs-changed', { detail: prefs }));
}

export function setLocale(locale, endpoint = null) {
    const next = locale === 'en' ? 'en' : 'vi';
    safeCookieSet('elecweb_locale', next);
    safeStorageSet('elecweb_locale', next);
    const prefs = getPrefs();
    syncControlsUI(prefs);
    syncServerPreference(endpoint, { locale: next });
    window.dispatchEvent(new CustomEvent('elecweb:prefs-changed', { detail: prefs }));
}

export function initPrefs(root = document) {
    const ac = new AbortController();
    const current = getPrefs();
    syncControlsUI(current);
    applyVatToPrices(root, current.vat);

    root.addEventListener(
        'click',
        (event) => {
            const vatBtn = event.target.closest('[data-pref-vat]');
            if (vatBtn) {
                event.preventDefault();
                setVatMode(vatBtn.dataset.prefVat, vatBtn.dataset.prefsEndpoint || null);
                return;
            }

            const localeBtn = event.target.closest('[data-pref-locale]');
            if (localeBtn) {
                event.preventDefault();
                setLocale(localeBtn.dataset.prefLocale, localeBtn.dataset.prefsEndpoint || null);
                const msg = localeBtn.dataset.localeNotice;
                if (msg) {
                    showToast({ type: 'info', title: 'Ngôn ngữ / Language', message: msg });
                }
                return;
            }

            const disabledCurrency = event.target.closest('[data-currency-disabled]');
            if (disabledCurrency) {
                event.preventDefault();
                showToast({
                    type: 'warning',
                    title: 'GBP',
                    message: disabledCurrency.dataset.currencyDisabledMessage || 'GBP tạm khóa: chưa tích hợp nguồn tỷ giá chính thức.',
                });
            }
        },
        { signal: ac.signal }
    );

    return () => ac.abort();
}
