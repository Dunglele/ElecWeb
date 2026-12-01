const FOCUSABLE_SELECTOR = [
    'a[href]',
    'area[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'iframe',
    'object',
    'embed',
    '[contenteditable]',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export function getFocusableElements(container) {
    if (!container) return [];
    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
        (el) => el.offsetParent !== null || el === document.activeElement
    );
}

/**
 * Creates a keyboard focus trap inside `container` with ESC callback, pause/resume support
 * for stacked overlays, and focus restoration.
 */
export function createFocusTrap(container, { onEscape, returnFocusTo, autoFocus = true } = {}) {
    const previouslyFocused = returnFocusTo || document.activeElement;
    let ac = null;

    const handleKeyDown = (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            if (typeof onEscape === 'function') onEscape();
            return;
        }

        if (event.key !== 'Tab') return;

        const focusables = getFocusableElements(container);
        if (focusables.length === 0) {
            event.preventDefault();
            container.focus?.();
            return;
        }

        const first = focusables[0];
        const last = focusables[focusables.length - 1];

        if (event.shiftKey) {
            if (document.activeElement === first || !container.contains(document.activeElement)) {
                event.preventDefault();
                last.focus();
            }
        } else if (document.activeElement === last || !container.contains(document.activeElement)) {
            event.preventDefault();
            first.focus();
        }
    };

    const activate = ({ moveFocus = false } = {}) => {
        if (ac) return;
        ac = new AbortController();
        document.addEventListener('keydown', handleKeyDown, { signal: ac.signal });

        if (moveFocus) {
            const focusables = getFocusableElements(container);
            const initialTarget = container.querySelector('[data-autofocus]') || focusables[0] || container;
            if (initialTarget && typeof initialTarget.focus === 'function') {
                requestAnimationFrame(() => initialTarget.focus({ preventScroll: true }));
            }
        }
    };

    const pause = () => {
        if (ac) {
            ac.abort();
            ac = null;
        }
    };

    const deactivate = ({ restoreFocus = true } = {}) => {
        pause();
        if (
            restoreFocus &&
            previouslyFocused &&
            typeof previouslyFocused.focus === 'function' &&
            document.contains(previouslyFocused)
        ) {
            previouslyFocused.focus({ preventScroll: true });
        }
    };

    activate({ moveFocus: autoFocus });

    return { activate, pause, deactivate };
}
