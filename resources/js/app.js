import { initOverlays, openOverlay, closeOverlay, closeAllOverlays } from './modules/overlay.js';
import { initToasts, showToast } from './modules/toast.js';
import { initPrefs, getPrefs, setVatMode, setLocale, applyVatToPrices } from './modules/prefs.js';
import { initSearch } from './modules/search.js';
import { initMegaMenu } from './modules/mega-menu.js';
import { initUiControls } from './modules/ui-controls.js';
import { initCatalog } from './modules/catalog.js';
import { initAuthCheckout } from './modules/auth-checkout.js';
import { initTools } from './modules/tools.js';
import { initCarousel } from './modules/carousel.js';
import { initSliders } from './modules/slider.js';
import { initCmsMedia } from './modules/cms-media.js';
import { initFirebaseAuth } from './modules/firebase-auth.js';
import { initVnAddressSelectors } from './modules/vn-address.js';
import { initN8nChatbot } from './modules/n8n-chatbot.js';
import { initAdminCharts } from './modules/admin-charts.js';

const mountedCleanups = new WeakMap();

/**
 * Mounts all lightweight UI modules on a root element (default: document).
 * Safe to call repeatedly on partial DOM updates: previous listeners on that root are torn down first.
 */
function initAll(root = document) {
    const existing = mountedCleanups.get(root);
    if (Array.isArray(existing)) {
        existing.forEach((cleanup) => {
            try {
                cleanup();
            } catch {
                // Ignore cleanup errors
            }
        });
    }

    const cleanups = [
        initOverlays(root),
        initToasts(root),
        initPrefs(root),
        initSearch(root),
        initMegaMenu(root),
        initUiControls(root),
        initCatalog(root),
        initAuthCheckout(root),
        initTools(root),
        initCarousel(root),
        initSliders(root),
        initCmsMedia(root),
        initFirebaseAuth(root),
        initVnAddressSelectors(root),
        initN8nChatbot(root),
        initAdminCharts(root),
    ];

    mountedCleanups.set(root, cleanups);
    return () => destroy(root);
}

function destroy(root = document) {
    const existing = mountedCleanups.get(root);
    if (Array.isArray(existing)) {
        existing.forEach((cleanup) => cleanup());
        mountedCleanups.delete(root);
    }
}

window.ElecWeb = {
    init: initAll,
    reinit: initAll,
    destroy,
    overlay: {
        open: openOverlay,
        close: closeOverlay,
        closeAll: closeAllOverlays,
    },
    toast: {
        show: showToast,
    },
    prefs: {
        get: getPrefs,
        setVatMode,
        setLocale,
        applyVatToPrices,
    },
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initAll(document), { once: true });
} else {
    initAll(document);
}
