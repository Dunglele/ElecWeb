import { CURRENCY } from './constants';

/**
 * Format price with Vietnamese Dong currency
 * @param {number} amount
 * @param {string} [currencyCode]
 * @returns {string}
 */
export function formatPrice(amount, currencyCode = CURRENCY.code) {
    if (amount == null || isNaN(amount)) return '—';
    return new Intl.NumberFormat(CURRENCY.locale, {
        style: 'currency',
        currency: currencyCode,
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
}

/**
 * Format number with thousands separator
 * @param {number} num
 * @returns {string}
 */
export function formatNumber(num) {
    if (num == null || isNaN(num)) return '—';
    return new Intl.NumberFormat(CURRENCY.locale).format(num);
}

/**
 * Format date to locale string
 * @param {string|Date} date
 * @param {string} [locale]
 * @returns {string}
 */
export function formatDate(date, locale = CURRENCY.locale) {
    if (!date) return '—';
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }).format(new Date(date));
}

/**
 * Format relative time (e.g. "2 hours ago")
 * @param {string|Date} date
 * @param {string} [locale]
 * @returns {string}
 */
export function formatRelativeTime(date, locale = CURRENCY.locale) {
    if (!date) return '—';
    const now = new Date();
    const then = new Date(date);
    const diffMs = now - then;
    const diffSec = Math.floor(diffMs / 1000);
    const diffMin = Math.floor(diffSec / 60);
    const diffHr = Math.floor(diffMin / 60);
    const diffDay = Math.floor(diffHr / 24);

    const rtf = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });

    if (diffDay > 30) return formatDate(date, locale);
    if (diffDay > 0) return rtf.format(-diffDay, 'day');
    if (diffHr > 0) return rtf.format(-diffHr, 'hour');
    if (diffMin > 0) return rtf.format(-diffMin, 'minute');
    return rtf.format(-diffSec, 'second');
}

/**
 * Truncate string with ellipsis
 * @param {string} str
 * @param {number} maxLen
 * @returns {string}
 */
export function truncate(str, maxLen = 100) {
    if (!str || str.length <= maxLen) return str || '';
    return str.slice(0, maxLen).trimEnd() + '…';
}

/**
 * Slugify a string
 * @param {string} str
 * @returns {string}
 */
export function slugify(str) {
    return str
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)+/g, '');
}
