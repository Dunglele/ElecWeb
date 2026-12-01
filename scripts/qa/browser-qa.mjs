/**
 * ElecWeb HUIT — Reproducible 6-Viewport Browser QA Script (CDP + Real Input Events)
 *
 * Uses local headless Google Chrome via Chrome DevTools Protocol (CDP) with real
 * `Input.dispatchMouseEvent` and `Input.dispatchKeyEvent` (NOT synthetic DOM.click / KeyboardEvent).
 *
 * Usage:
 *   node scripts/qa/browser-qa.mjs [BASE_URL]
 *   Default BASE_URL: http://elecweb-huit.test
 *
 * Scope & Limits:
 *   - Verifies public storefront routes, populated /compare?ids[]=..., mobile Filter Drawer,
 *     Modal real Tab focus-trap + Escape focus restore, VAT toggle, and /tools calculator.
 *   - Does NOT yet verify authenticated Account (9 menus), Admin (9 modules), non-empty Cart/Checkout
 *     POST flows, Lighthouse scores, or full WCAG 2.1 AA contrast/screen-reader audits.
 */
import { spawn } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const REPO_ROOT = path.resolve(__dirname, '../..');
const BASE_URL = (process.argv[2] || 'http://elecweb-huit.test').replace(/\/$/, '');
const OUT_DIR = path.join(REPO_ROOT, 'docs/verification/browser');
const CHROME_BIN = process.env.CHROME_BIN || '/usr/bin/google-chrome';

const VIEWPORTS = [
    { w: 360, h: 800 },
    { w: 390, h: 844 },
    { w: 768, h: 1024 },
    { w: 1024, h: 768 },
    { w: 1280, h: 800 },
    { w: 1440, h: 900 },
];

async function launchChrome() {
    const port = 9333 + Math.floor(Math.random() * 400);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            `--user-data-dir=/tmp/elecweb-qa-chrome-${port}`,
            'about:blank',
        ],
        { stdio: ['ignore', 'pipe', 'pipe'] }
    );

    const deadline = Date.now() + 15000;
    while (Date.now() < deadline) {
        try {
            const res = await fetch(`http://127.0.0.1:${port}/json/list`);
            if (res.ok) {
                const targets = await res.json();
                const pageTarget = targets.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
                if (pageTarget) return { proc, wsUrl: pageTarget.webSocketDebuggerUrl };
            }
        } catch {
            // wait for Chrome CDP
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    proc.kill('SIGKILL');
    throw new Error(`Failed to launch headless Chrome at ${CHROME_BIN}`);
}

class CDPClient {
    constructor(ws) {
        this.ws = ws;
        this.seq = 0;
        this.pending = new Map();
        this.listeners = new Map();

        ws.addEventListener('message', (ev) => {
            const msg = JSON.parse(String(ev.data));
            if (msg.id && this.pending.has(msg.id)) {
                const { resolve, reject } = this.pending.get(msg.id);
                this.pending.delete(msg.id);
                if (msg.error) reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else resolve(msg.result);
            } else if (msg.method) {
                (this.listeners.get(msg.method) || []).forEach((fn) => fn(msg.params));
            }
        });
    }

    send(method, params = {}) {
        const id = ++this.seq;
        return new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
            this.ws.send(JSON.stringify({ id, method, params }));
        });
    }

    on(method, fn) {
        if (!this.listeners.has(method)) this.listeners.set(method, []);
        this.listeners.get(method).push(fn);
    }

    async eval(expression) {
        const res = await this.send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true,
        });
        if (res.exceptionDetails) {
            throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text || 'Eval error');
        }
        return res.result?.value;
    }

    /** Real browser mouse click using CDP Input.dispatchMouseEvent at element center */
    async realClick(selector) {
        const box = await this.eval(`(() => {
            const el = document.querySelector(${JSON.stringify(selector)});
            if (!el) return null;
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
        })()`);
        if (!box || box.w === 0 || box.h === 0) {
            throw new Error(`Element not visible for realClick: ${selector}`);
        }
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
        await this.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await new Promise((r) => setTimeout(r, 150));
    }

    /** Real browser keyboard press using CDP Input.dispatchKeyEvent */
    async realKey(key, { shift = false } = {}) {
        const keyMap = {
            Tab: { key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 },
            Escape: { key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 },
            Enter: { key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 },
            ArrowRight: { key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 },
            ArrowLeft: { key: 'ArrowLeft', code: 'ArrowLeft', windowsVirtualKeyCode: 37 },
            Home: { key: 'Home', code: 'Home', windowsVirtualKeyCode: 36 },
            End: { key: 'End', code: 'End', windowsVirtualKeyCode: 35 },
        };
        const def = keyMap[key] || { key, code: key, windowsVirtualKeyCode: 0 };
        const modifiers = shift ? 8 : 0; // 8 = Shift
        await this.send('Input.dispatchKeyEvent', { type: 'keyDown', ...def, modifiers });
        await this.send('Input.dispatchKeyEvent', { type: 'keyUp', ...def, modifiers });
        await new Promise((r) => setTimeout(r, 80));
    }

    /** Real horizontal pointer drag swipe using CDP mouse events on non-interactive area */
    async realSwipe(selector, dx = -90) {
        const box = await this.eval(`(() => {
            const el = document.querySelector(${JSON.stringify(selector)});
            if (!el) return null;
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width * 0.72, y: r.top + 26, w: r.width, h: r.height };
        })()`);
        if (!box || box.w === 0 || box.h === 0) {
            throw new Error(`Element not visible for realSwipe: ${selector}`);
        }
        const x1 = box.x;
        const x2 = box.x + dx;
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: x1, y: box.y });
        await this.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: x1, y: box.y, button: 'left', clickCount: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: (x1 + x2) / 2, y: box.y, buttons: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: x2, y: box.y, buttons: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: x2, y: box.y, button: 'left', clickCount: 1 });
        await new Promise((r) => setTimeout(r, 150));
    }
}

async function waitForLoad(cdp, timeoutMs = 10000) {
    return new Promise((resolve) => {
        let done = false;
        const finish = () => {
            if (!done) {
                done = true;
                setTimeout(resolve, 250);
            }
        };
        cdp.on('Page.loadEventFired', finish);
        setTimeout(finish, timeoutMs);
    });
}

async function discoverLiveSeedUrls() {
    const html = await (await fetch(`${BASE_URL}/search`)).text();
    const pdpMatch = html.match(/\/p\/[^"' ]+/);
    const idMatches = [...html.matchAll(/data-compare-checkbox[\s\S]{0,120}?value="(\d+)"|value="(\d+)"[\s\S]{0,120}?data-compare-checkbox/g)]
        .map((m) => m[1] || m[2])
        .filter(Boolean);
    const uniqueIds = [...new Set(idMatches)].slice(0, 3);
    return {
        pdpPath: pdpMatch ? pdpMatch[0] : '/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE',
        compareIds: uniqueIds,
    };
}

async function main() {
    await mkdir(OUT_DIR, { recursive: true });
    const { pdpPath, compareIds } = await discoverLiveSeedUrls();
    const comparePath = compareIds.length >= 2
        ? `/compare?${compareIds.map((id) => `ids[]=${encodeURIComponent(id)}`).join('&')}`
        : '/compare';

    const PAGES = [
        { key: 'home', path: '/', shots: [360, 1440] },
        { key: 'catalog', path: '/c/semiconductors-mcu', shots: [360, 1440] },
        { key: 'pdp', path: pdpPath, shots: [360, 1440] },
        { key: 'compare', path: comparePath, shots: [390, 1280] },
        { key: 'cart', path: '/cart', shots: [390] },
        { key: 'tools', path: '/tools', shots: [768] },
        { key: 'login', path: '/login', shots: [390] },
        { key: 'admin-login', path: '/admin/login', shots: [1024] },
        { key: 'ui-kit', path: '/ui-kit', shots: [360, 1440] },
    ];

    const { proc, wsUrl } = await launchChrome();
    const ws = new WebSocket(wsUrl);
    await new Promise((resolve, reject) => {
        ws.addEventListener('open', resolve, { once: true });
        ws.addEventListener('error', reject, { once: true });
    });

    const cdp = new CDPClient(ws);
    await cdp.send('Page.enable');
    await cdp.send('Runtime.enable');
    await cdp.send('Network.enable');

    let currentConsoleErrors = [];
    let currentFailedAssets = [];
    cdp.on('Runtime.consoleAPICalled', (p) => {
        if (p.type === 'error') {
            currentConsoleErrors.push((p.args || []).map((a) => a.value ?? a.description ?? '').join(' '));
        }
    });
    cdp.on('Runtime.exceptionThrown', (p) => {
        currentConsoleErrors.push(p.exceptionDetails?.exception?.description || p.exceptionDetails?.text || 'Exception');
    });
    cdp.on('Network.responseReceived', (p) => {
        if (p.response && p.response.status >= 400) {
            currentFailedAssets.push(`${p.response.status} ${p.response.url}`);
        }
    });

    const results = [];
    const screenshots = [];

    try {
        for (const page of PAGES) {
            for (const vp of VIEWPORTS) {
                currentConsoleErrors = [];
                currentFailedAssets = [];

                await cdp.send('Emulation.setDeviceMetricsOverride', {
                    width: vp.w,
                    height: vp.h,
                    deviceScaleFactor: 1,
                    mobile: vp.w < 768,
                });

                const loaded = waitForLoad(cdp);
                await cdp.send('Page.navigate', { url: `${BASE_URL}${page.path}` });
                await loaded;

                const metrics = await cdp.eval(`(() => {
                    const doc = document.documentElement;
                    const header = document.querySelector('header');
                    const canonical = document.querySelector('link[rel="canonical"]')?.getAttribute('href') || null;
                    const ldScripts = Array.from(document.querySelectorAll('script[type="application/ld+json"]'));
                    let ldValid = true;
                    for (const s of ldScripts) {
                        try { JSON.parse(s.textContent || ''); } catch { ldValid = false; }
                    }
                    const visibleSpinners = Array.from(document.querySelectorAll('.ew-spinner'))
                        .filter((el) => getComputedStyle(el).display !== 'none').length;
                    return {
                        scrollWidth: doc.scrollWidth,
                        innerWidth: window.innerWidth,
                        overflowPx: Math.max(0, doc.scrollWidth - window.innerWidth),
                        h1Count: document.querySelectorAll('h1').length,
                        headerNodes: header ? header.querySelectorAll('*').length : 0,
                        totalNodes: document.querySelectorAll('*').length,
                        hasSkipLink: !!document.querySelector('.ew-skip-link'),
                        canonical,
                        jsonLdCount: ldScripts.length,
                        jsonLdValid: ldValid,
                        visibleIdleSpinners: visibleSpinners,
                        brokenImgs: Array.from(document.images).filter((img) => img.complete && img.naturalWidth === 0).map((img) => img.src),
                    };
                })()`);

                if (page.shots.includes(vp.w)) {
                    const shotName = `${page.key}-${vp.w}.png`;
                    const shot = await cdp.send('Page.captureScreenshot', { format: 'png' });
                    await writeFile(path.join(OUT_DIR, shotName), Buffer.from(shot.data, 'base64'));
                    screenshots.push(shotName);
                }

                results.push({
                    page: page.key,
                    path: page.path,
                    viewport: vp.w,
                    ...metrics,
                    consoleErrors: [...currentConsoleErrors],
                    failedAssets: [...currentFailedAssets],
                });
            }
        }

        // === REAL CDP INPUT INTERACTIVE TESTS ===
        const realInputChecks = {};

        // A. Real mouse click on Modal trigger + real Tab cycling inside modal + real Escape close & focus restore
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
        let loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/ui-kit` });
        await loaded;

        await cdp.realClick('[data-modal-open="ew-demo-modal"]');
        const modalOpened = await cdp.eval(`!document.getElementById('ew-demo-modal').classList.contains('hidden') && document.body.classList.contains('ew-scroll-lock')`);
        let allTabsStayedInside = true;
        for (let i = 0; i < 6; i++) {
            await cdp.realKey('Tab');
            const inside = await cdp.eval(`document.getElementById('ew-demo-modal').contains(document.activeElement)`);
            if (!inside) allTabsStayedInside = false;
        }
        await cdp.realKey('Escape');
        const modalClosedAndRestored = await cdp.eval(`document.getElementById('ew-demo-modal').classList.contains('hidden') && !document.body.classList.contains('ew-scroll-lock') && document.activeElement === document.querySelector('[data-modal-open="ew-demo-modal"]')`);
        realInputChecks.modalRealClickTabTrapEscRestore = Boolean(modalOpened && allTabsStayedInside && modalClosedAndRestored);

        // B. Real mouse click on VAT toggle
        const priceBefore = await cdp.eval(`document.querySelector('[data-price-excl]')?.textContent?.trim()`);
        await cdp.realClick('[data-pref-vat="incl"]');
        const priceIncl = await cdp.eval(`document.querySelector('[data-price-excl]')?.textContent?.trim()`);
        await cdp.realClick('[data-pref-vat="excl"]');
        const priceExcl = await cdp.eval(`document.querySelector('[data-price-excl]')?.textContent?.trim()`);
        realInputChecks.vatRealClickToggle = Boolean(priceBefore && priceIncl !== priceBefore && priceExcl === priceBefore);

        // C. Real Catalog Compare selection (2 items -> real click Compare submit -> navigates to /compare?ids[]=...)
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/c/semiconductors-mcu` });
        await loaded;
        await cdp.realClick('table tbody tr:nth-child(1) [data-compare-checkbox]');
        await cdp.realClick('table tbody tr:nth-child(2) [data-compare-checkbox]');
        const compareBtnEnabled = await cdp.eval(`!document.querySelector('[data-compare-submit]').disabled`);
        const navCompare = waitForLoad(cdp);
        await cdp.realClick('[data-compare-submit]');
        await navCompare;
        const compareNavUrl = await cdp.eval(`window.location.pathname + window.location.search`);
        realInputChecks.catalogRealCompareFlow = Boolean(compareBtnEnabled && compareNavUrl.startsWith('/compare?') && compareNavUrl.includes('ids'));

        // D. Real Mobile 360px Filter Drawer open + real Tab trap + real Escape close
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 360, height: 800, deviceScaleFactor: 1, mobile: true });
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/c/semiconductors-mcu` });
        await loaded;
        await cdp.realClick('[data-drawer-open="ew-catalog-filter-drawer"]');
        const drawerOpen = await cdp.eval(`!document.getElementById('ew-catalog-filter-drawer').classList.contains('hidden')`);
        await cdp.realKey('Tab');
        const drawerFocusInside = await cdp.eval(`document.getElementById('ew-catalog-filter-drawer').contains(document.activeElement)`);
        await cdp.realKey('Escape');
        const drawerClosed = await cdp.eval(`document.getElementById('ew-catalog-filter-drawer').classList.contains('hidden')`);
        realInputChecks.mobileFilterDrawerRealInput = Boolean(drawerOpen && drawerFocusInside && drawerClosed);

        // E. Homepage Carousel: Placement above Hero + 6-viewport (+125% text zoom) height/heroTop stability + real Click/Key/Focus-preservation/Swipe
        const carouselStability = [];
        let carouselAboveHeroAll = true;
        let carouselNoClipAll = true;
        for (const vp of [...VIEWPORTS, { w: 360, h: 800, textZoomPct: 125 }]) {
            await cdp.send('Emulation.setDeviceMetricsOverride', {
                width: vp.w,
                height: vp.h,
                deviceScaleFactor: 1,
                mobile: vp.w < 768,
            });
            loaded = waitForLoad(cdp);
            await cdp.send('Page.navigate', { url: `${BASE_URL}/` });
            await loaded;
            if (vp.textZoomPct) {
                await cdp.eval(`document.documentElement.style.fontSize = '${vp.textZoomPct}%'`);
                await new Promise((r) => setTimeout(r, 100));
            }
            const slideMetrics = [];
            for (let s = 0; s < 3; s++) {
                await cdp.realClick(`[data-carousel-dot="${s}"]`);
                const m = await cdp.eval(`(() => {
                    const c = document.querySelector('[data-carousel]');
                    const vpEl = document.querySelector('[data-carousel-viewport]');
                    const hero = document.querySelector('h1')?.closest('section');
                    const slides = Array.from(document.querySelectorAll('[data-carousel-slide]'));
                    const active = slides[${s}];
                    const cRect = c.getBoundingClientRect();
                    const vpRect = vpEl.getBoundingClientRect();
                    const hRect = hero ? hero.getBoundingClientRect() : null;
                    return {
                        activeIdx: slides.findIndex((x) => x.getAttribute('aria-hidden') === 'false' && !x.inert),
                        vpHeight: Math.round(vpRect.height * 100) / 100,
                        heroTop: hRect ? Math.round(hRect.top * 100) / 100 : null,
                        aboveHero: hRect ? cRect.bottom <= hRect.top + 1 : false,
                        clipped: active.scrollHeight > active.clientHeight + 2,
                    };
                })()`);
                slideMetrics.push(m);
                if (!m.aboveHero) carouselAboveHeroAll = false;
                if (m.clipped) carouselNoClipAll = false;
            }
            const heights = slideMetrics.map((m) => m.vpHeight);
            const heroTops = slideMetrics.map((m) => m.heroTop);
            const heightDelta = Math.round((Math.max(...heights) - Math.min(...heights)) * 100) / 100;
            const heroTopDelta = Math.round((Math.max(...heroTops) - Math.min(...heroTops)) * 100) / 100;
            carouselStability.push({
                viewport: vp.textZoomPct ? `${vp.w}-zoom${vp.textZoomPct}` : String(vp.w),
                vpHeights: heights,
                heightDelta,
                heroTops,
                heroTopDelta,
                stable: heightDelta === 0 && heroTopDelta === 0,
            });
        }

        // Real Focus Preservation & Keyboard/Swipe Regression at 1440px
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/` });
        await loaded;

        // Focus carousel root, then real Tab into Slide 1 primary CTA
        await cdp.eval(`document.querySelector('[data-carousel]').focus()`);
        await cdp.realKey('Tab');
        const focusedSlide1Cta = await cdp.eval(`(() => {
            const s0 = document.querySelectorAll('[data-carousel-slide]')[0];
            return s0.contains(document.activeElement) && document.activeElement.getAttribute('href') === '/search';
        })()`);

        // Real ArrowRight while focused on Slide 1 CTA -> must move focus to visible Slide 2 CTA & inert Slide 1
        await cdp.realKey('ArrowRight');
        const afterArrowRight = await cdp.eval(`(() => {
            const slides = document.querySelectorAll('[data-carousel-slide]');
            return slides[1].getAttribute('aria-hidden') === 'false'
                && !slides[1].inert
                && slides[0].inert
                && slides[0].getAttribute('aria-hidden') === 'true'
                && slides[1].contains(document.activeElement)
                && document.activeElement.getAttribute('href') === '/bom';
        })()`);

        // Real End -> Slide 3 CTA focused
        await cdp.realKey('End');
        const afterEnd = await cdp.eval(`(() => {
            const slides = document.querySelectorAll('[data-carousel-slide]');
            return slides[2].getAttribute('aria-hidden') === 'false'
                && slides[2].contains(document.activeElement)
                && document.activeElement.getAttribute('href') === '/tools';
        })()`);

        // Real Home -> Slide 1 CTA focused
        await cdp.realKey('Home');
        const afterHome = await cdp.eval(`(() => {
            const slides = document.querySelectorAll('[data-carousel-slide]');
            return slides[0].getAttribute('aria-hidden') === 'false'
                && slides[0].contains(document.activeElement)
                && document.activeElement.getAttribute('href') === '/search';
        })()`);

        // Real Tab traversal must never enter inert/hidden slides
        let tabEnteredHiddenSlide = false;
        for (let t = 0; t < 8; t++) {
            await cdp.realKey('Tab');
            const inHidden = await cdp.eval(`(() => {
                const el = document.activeElement;
                const slide = el?.closest?.('[data-carousel-slide]');
                return Boolean(slide && (slide.inert || slide.getAttribute('aria-hidden') === 'true'));
            })()`);
            if (inHidden) tabEnteredHiddenSlide = true;
        }

        // Real Prev/Next click + Real pointer drag swipe
        await cdp.realClick('[data-carousel-next]');
        const afterNextClick = await cdp.eval(`document.querySelectorAll('[data-carousel-slide]')[1].getAttribute('aria-hidden') === 'false'`);
        await cdp.realClick('[data-carousel-prev]');
        const afterPrevClick = await cdp.eval(`document.querySelectorAll('[data-carousel-slide]')[0].getAttribute('aria-hidden') === 'false'`);
        await cdp.realSwipe('[data-carousel-viewport]', -100);
        const afterSwipeLeft = await cdp.eval(`document.querySelectorAll('[data-carousel-slide]')[1].getAttribute('aria-hidden') === 'false'`);
        await cdp.realClick('[data-carousel-dot="0"]');

        realInputChecks.carouselAboveHeroAllViewports = carouselAboveHeroAll;
        realInputChecks.carouselNoTextClipAllViewports = carouselNoClipAll;
        realInputChecks.carouselZeroHeightAndHeroShiftAll6ViewportsAndZoom = carouselStability.every((x) => x.stable);
        realInputChecks.carouselFocusPreservedOnTabArrowHomeEnd = Boolean(focusedSlide1Cta && afterArrowRight && afterEnd && afterHome && !tabEnteredHiddenSlide);
        realInputChecks.carouselRealClickAndSwipe = Boolean(afterNextClick && afterPrevClick && afterSwipeLeft);

        const report = {
            baseUrl: BASE_URL,
            timestamp: new Date().toISOString(),
            comparePathTested: comparePath,
            pdpPathTested: pdpPath,
            totalChecks: results.length,
            overflowFailures: results.filter((r) => r.overflowPx > 0),
            consoleErrorPages: results.filter((r) => r.consoleErrors.length > 0),
            failedAssetPages: results.filter((r) => r.failedAssets.length > 0),
            brokenImagePages: results.filter((r) => r.brokenImgs.length > 0),
            h1Violations: results.filter((r) => r.h1Count !== 1),
            headerDomOver350: results.filter((r) => r.headerNodes >= 350),
            unexpectedIdleSpinners: results.filter((r) => r.page !== 'ui-kit' && r.visibleIdleSpinners > 0),
            realInputChecks,
            carouselStability,
            screenshots,
            results,
        };

        await writeFile(path.join(OUT_DIR, 'qa-results.json'), JSON.stringify(report, null, 2));
        console.log(JSON.stringify({
            totalChecks: report.totalChecks,
            comparePathTested: report.comparePathTested,
            overflowFailures: report.overflowFailures.length,
            consoleErrorPages: report.consoleErrorPages.length,
            failedAssetPages: report.failedAssetPages.length,
            brokenImagePages: report.brokenImagePages.length,
            h1Violations: report.h1Violations.length,
            headerDomOver350: report.headerDomOver350.length,
            unexpectedIdleSpinners: report.unexpectedIdleSpinners.length,
            realInputChecks: report.realInputChecks,
            screenshotsCount: report.screenshots.length,
        }, null, 2));
    } finally {
        ws.close();
        proc.kill('SIGKILL');
    }
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
