/**
 * ElecWeb HUIT — True End-to-End Predictive Search p95 (>= 30 samples via MutationObserver + rAF)
 * & Real Core Web Vitals (LCP, CLS, FCP) via PerformanceObserver in Headless Chrome CDP.
 *
 * Usage:
 *   node scripts/qa/predictive-and-vitals-qa.mjs [BASE_URL]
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

async function launchChrome() {
    const port = 9633 + Math.floor(Math.random() * 200);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            `--user-data-dir=/tmp/elecweb-perf-chrome-${port}`,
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
                const page = targets.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
                if (page) return { proc, wsUrl: page.webSocketDebuggerUrl };
            }
        } catch { /* wait */ }
        await new Promise((r) => setTimeout(r, 200));
    }
    proc.kill('SIGKILL');
    throw new Error('Failed to launch Chrome CDP');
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
    off(method, fn) {
        const arr = this.listeners.get(method);
        if (!arr) return;
        const idx = arr.indexOf(fn);
        if (idx !== -1) arr.splice(idx, 1);
    }
    async eval(expression) {
        const res = await this.send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (res.exceptionDetails) throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text || 'Eval error');
        return res.result?.value;
    }
}

async function waitForLoad(cdp, timeoutMs = 12000) {
    return new Promise((resolve) => {
        let done = false;
        const finish = () => {
            if (!done) {
                done = true;
                cdp.off('Page.loadEventFired', finish);
                setTimeout(resolve, 400);
            }
        };
        cdp.on('Page.loadEventFired', finish);
        setTimeout(finish, timeoutMs);
    });
}

function percentile(arr, p) {
    if (!arr.length) return null;
    const s = [...arr].sort((a, b) => a - b);
    const idx = Math.min(s.length - 1, Math.ceil((p / 100) * s.length) - 1);
    return Number(s[idx].toFixed(1));
}

async function main() {
    await mkdir(OUT_DIR, { recursive: true });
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

    // Inject PerformanceObserver for real LCP + CLS before page loads
    await cdp.send('Page.addScriptToEvaluateOnNewDocument', {
        source: `
            window.__ewVitals = { lcpMs: null, cls: 0, fcpMs: null };
            try {
                new PerformanceObserver((list) => {
                    const entries = list.getEntries();
                    const last = entries[entries.length - 1];
                    if (last) window.__ewVitals.lcpMs = Math.round(last.startTime);
                }).observe({ type: 'largest-contentful-paint', buffered: true });
            } catch {}
            try {
                new PerformanceObserver((list) => {
                    for (const entry of list.getEntries()) {
                        if (!entry.hadRecentInput) window.__ewVitals.cls += entry.value;
                    }
                }).observe({ type: 'layout-shift', buffered: true });
            } catch {}
            try {
                new PerformanceObserver((list) => {
                    for (const entry of list.getEntries()) {
                        if (entry.name === 'first-contentful-paint') window.__ewVitals.fcpMs = Math.round(entry.startTime);
                    }
                }).observe({ type: 'paint', buffered: true });
            } catch {}
        `,
    });

    try {
        // 1. Real Core Web Vitals (LCP, CLS, FCP) on Home, Catalog, PDP
        await cdp.send('Page.bringToFront');
        const vitals = [];
        for (const t of [
            { key: 'home-1440', path: '/', w: 1440, h: 900 },
            { key: 'home-360', path: '/', w: 360, h: 800 },
            { key: 'catalog-1440', path: '/c/semiconductors-mcu', w: 1440, h: 900 },
            { key: 'pdp-1440', path: '/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE', w: 1440, h: 900 },
        ]) {
            await cdp.send('Page.navigate', { url: 'about:blank' });
            await new Promise((r) => setTimeout(r, 100));
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: t.w, height: t.h, deviceScaleFactor: 1, mobile: t.w < 768 });
            const loaded = waitForLoad(cdp);
            await cdp.send('Page.navigate', { url: `${BASE_URL}${t.path}` });
            await loaded;
            // Ensure fonts + compositor paint + LCP entry flush in headless mode
            await cdp.eval(`(async () => {
                if (document.fonts && document.fonts.ready) await document.fonts.ready;
                await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
            })()`);
            await cdp.send('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: 10, height: 10, scale: 1 } });
            await new Promise((r) => setTimeout(r, 150));
            const v = await cdp.eval(`(() => {
                const paintFcp = performance.getEntriesByType('paint').find((e) => e.name === 'first-contentful-paint');
                const fcp = window.__ewVitals.fcpMs ?? (paintFcp ? Math.round(paintFcp.startTime) : null);
                return {
                    lcpMs: window.__ewVitals.lcpMs,
                    fcpMs: fcp,
                    cls: Number(window.__ewVitals.cls.toFixed(4)),
                };
            })()`);
            vitals.push({ key: t.key, ...v });
        }

        // 2. True End-to-End Predictive Search p95 (30 samples: final Input.insertText -> MutationObserver + rAF)
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
        const loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/` });
        await loaded;

        const queries = [
            'STM', 'ESP', 'STLINK', 'IRLZ', 'LM25', '10k', 'Mean', 'Omron', 'USB', '100n',
            'STM32', 'ESP32', 'MOSFET', 'Relay', 'Sensor', 'MCU', 'Buck', 'LDO', 'Resistor', 'Cap',
            'V3MINIE', 'WROOM', '44N', '2596', 'C6', 'S3', 'Vishay', 'Murata', 'Texas', 'TE',
        ];

        const e2eSamples = [];
        for (const q of queries) {
            // Focus & clear omnibox input
            await cdp.eval(`(() => {
                const inp = document.querySelector('[data-omnibox-input]');
                const dd = document.querySelector('[data-omnibox-dropdown]');
                if (inp) { inp.focus(); inp.value = ''; }
                if (dd) { dd.classList.add('hidden'); while (dd.firstChild) dd.removeChild(dd.firstChild); }
            })()`);

            // Arm MutationObserver + rAF timer BEFORE final Input.insertText
            const waitPromise = cdp.eval(`new Promise((resolve) => {
                const dd = document.querySelector('[data-omnibox-dropdown]');
                const tStart = performance.now();
                window.__ewPredStart = tStart;
                const obs = new MutationObserver(() => {
                    if (!dd.classList.contains('hidden') && dd.children.length > 0) {
                        obs.disconnect();
                        requestAnimationFrame(() => resolve(Number((performance.now() - window.__ewPredStart).toFixed(1))));
                    }
                });
                obs.observe(dd, { childList: true, attributes: true, attributeFilter: ['class'] });
                setTimeout(() => { obs.disconnect(); resolve(null); }, 2500);
            })`);

            // Dispatch real browser Input.insertText and mark exact end-of-input timestamp
            await cdp.send('Input.insertText', { text: q });
            await cdp.eval(`(() => {
                window.__ewPredStart = performance.now();
                const inp = document.querySelector('[data-omnibox-input]');
                inp?.dispatchEvent(new Event('input', { bubbles: true }));
            })()`);

            const ms = await waitPromise;
            if (typeof ms === 'number') e2eSamples.push(ms);
        }

        const report = {
            baseUrl: BASE_URL,
            timestamp: new Date().toISOString(),
            environment: 'Local Lerd PHP 8.5 + MySQL 8.4 (seeded catalog), Headless Chrome CDP, localhost network',
            webVitalsRealObserver: vitals,
            predictiveSearchEndToEnd: {
                method: 'Input.insertText -> debounce 200ms -> fetch /api/search/suggest -> MutationObserver + rAF DOM render',
                attemptedSamples: queries.length,
                completedSamples: e2eSamples.length,
                p50Ms: percentile(e2eSamples, 50),
                p95Ms: percentile(e2eSamples, 95),
                minMs: e2eSamples.length ? Math.min(...e2eSamples) : null,
                maxMs: e2eSamples.length ? Math.max(...e2eSamples) : null,
                under300msTarget: percentile(e2eSamples, 95) !== null && percentile(e2eSamples, 95) < 300,
            },
            lighthouseNote: 'Lighthouse CLI not installed in environment; real LCP/FCP/CLS measured via PerformanceObserver above (INP & Lighthouse numeric scores not measured).',
        };

        await writeFile(path.join(OUT_DIR, 'predictive-vitals-results.json'), JSON.stringify(report, null, 2));
        console.log(JSON.stringify(report, null, 2));
    } finally {
        ws.close();
        proc.kill('SIGKILL');
    }
}

main().catch((err) => { console.error(err); process.exit(1); });
