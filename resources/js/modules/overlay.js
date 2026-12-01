import { createFocusTrap } from './focus-trap.js';

const activeStack = [];

function syncBodyScrollLock() {
    document.body.classList.toggle('ew-scroll-lock', activeStack.length > 0);
}

function getTopOverlay() {
    return activeStack.length > 0 ? activeStack[activeStack.length - 1] : null;
}

function setExpandedTriggers(id, expanded) {
    document.querySelectorAll(`[aria-controls="${CSS.escape(id)}"]`).forEach((btn) => {
        btn.setAttribute('aria-expanded', String(expanded));
    });
}

export function openOverlay(id, triggerEl = null) {
    const overlay = document.getElementById(id);
    if (!overlay) return;

    // Already open
    if (activeStack.some((item) => item.id === id)) return;

    // Pause current top overlay's trap so only the new top overlay handles Tab & ESC
    const currentTop = getTopOverlay();
    if (currentTop) {
        currentTop.trap.pause();
    }

    const panel = overlay.querySelector('[data-overlay-panel]') || overlay;
    overlay.classList.remove('hidden');
    overlay.setAttribute('aria-hidden', 'false');
    setExpandedTriggers(id, true);

    const trap = createFocusTrap(panel, {
        returnFocusTo: triggerEl || document.activeElement,
        onEscape: () => {
            // Only the top-most overlay responds to Escape
            if (getTopOverlay()?.id === id) {
                closeOverlay(id);
            }
        },
        autoFocus: true,
    });

    activeStack.push({ id, overlay, panel, trap });
    syncBodyScrollLock();
}

export function closeOverlay(id, { restoreFocus = true } = {}) {
    const idx = activeStack.findIndex((item) => item.id === id);
    if (idx === -1) return;

    const wasTop = idx === activeStack.length - 1;
    const [entry] = activeStack.splice(idx, 1);

    entry.overlay.classList.add('hidden');
    entry.overlay.setAttribute('aria-hidden', 'true');
    setExpandedTriggers(id, false);

    // Release trap and restore focus if this was the active top overlay
    entry.trap.deactivate({ restoreFocus: wasTop && restoreFocus });

    // Resume the newly exposed top overlay's trap (without overriding restored focus inside it)
    const nextTop = getTopOverlay();
    if (wasTop && nextTop) {
        const focusInsideNext = nextTop.panel.contains(document.activeElement);
        nextTop.trap.activate({ moveFocus: !focusInsideNext });
    }

    syncBodyScrollLock();
}

export function closeAllOverlays({ restoreFocus = true } = {}) {
    // Close from top down; restore focus only on the outermost (bottom) overlay
    while (activeStack.length > 0) {
        const isLast = activeStack.length === 1;
        const top = activeStack[activeStack.length - 1];
        closeOverlay(top.id, { restoreFocus: restoreFocus && isLast });
    }
}

export function initOverlays(root = document) {
    const ac = new AbortController();

    root.addEventListener(
        'click',
        (event) => {
            const openBtn = event.target.closest('[data-modal-open], [data-drawer-open]');
            if (openBtn) {
                const targetId = openBtn.getAttribute('data-modal-open') || openBtn.getAttribute('data-drawer-open');
                if (targetId) {
                    event.preventDefault();
                    openOverlay(targetId, openBtn);
                }
                return;
            }

            const closeBtn = event.target.closest('[data-overlay-close]');
            if (closeBtn) {
                const targetId = closeBtn.getAttribute('data-overlay-close') || closeBtn.closest('[data-overlay]')?.id;
                if (targetId) {
                    event.preventDefault();
                    closeOverlay(targetId);
                }
                return;
            }

            const backdrop = event.target.closest('[data-overlay-backdrop]');
            if (backdrop && event.target === backdrop) {
                const parentOverlay = backdrop.closest('[data-overlay]');
                if (parentOverlay?.id && getTopOverlay()?.id === parentOverlay.id) {
                    closeOverlay(parentOverlay.id);
                }
            }
        },
        { signal: ac.signal }
    );

    return () => {
        ac.abort();

        // Release all active traps/overlays owned by this root (or entire stack for document)
        if (root === document) {
            closeAllOverlays({ restoreFocus: true });
            return;
        }

        const ownedIds = activeStack
            .filter((entry) => root.contains(entry.overlay))
            .map((entry) => entry.id)
            .reverse();

        ownedIds.forEach((id, index) => {
            closeOverlay(id, { restoreFocus: index === ownedIds.length - 1 });
        });
    };
}
