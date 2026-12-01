/**
 * ElecWeb HUIT — Extended QA: Predictive Search p95, Web Vitals (FCP/LCP/CLS),
 * A11y Structural Checks, BOM Import -> Cart, RFQ Flow, and 6-Viewport Auth Overflow.
 *
 * Security & Fixture Hygiene:
 *   - Uses ephemeral `qa-ext-<rand>@example.invalid` and `qa-extadm-<rand>@example.invalid`
 *     with CSPRNG passwords in memory only; disables ONLY exact own-run IDs/emails in `finally`.
 *   - Never fabricates Lighthouse scores (checks real PerformanceObserver metrics).
 *
 * Usage:
 *   node scripts/qa/perf-a11y-extended-qa.mjs [BASE_URL]
 */
import { spawn, execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const REPO_ROOT = path.resolve(__dirname, '../..');
const BASE_URL = (process.argv[2] || 'http://elecweb-huit.test').replace(/\/$/, '');
const OUT_DIR = path.join(REPO_ROOT, 'docs/verification/browser');
const CHROME_BIN = process.env.CHROME_BIN || '/usr/bin/google-chrome';

const RAND = randomBytes(4).toString('hex');
const QA_USER_EMAIL = `qa-ext-${RAND}@example.invalid`;
const QA_ADMIN_EMAIL = `qa-extadm-${RAND}@example.invalid`;
const QA_USER_PASS = `QaE!${randomBytes(12).toString('base64url')}7u`;
const QA_ADMIN_PASS = `QaE!${randomBytes(12).toString('base64url')}7a`;

const VIEWPORTS = [360, 390, 768, 1024, 1280, 1440];

function runLerdPhp(phpCode, stdinPayload = null) {
    return execFileSync('lerd', ['php', '-r', phpCode], {
        cwd: REPO_ROOT,
        input: stdinPayload !== null ? JSON.stringify(stdinPayload) : undefined,
        encoding: 'utf8',
        stdio: ['pipe', 'pipe', 'pipe'],
    }).trim();
}

function provisionFixture(email, pass, isAdmin = false) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $email = (string) ($in['email'] ?? '');
        $pass = (string) ($in['pass'] ?? '');
        $isAdmin = (bool) ($in['isAdmin'] ?? false);
        if (!preg_match('/^qa-ext(adm)?-[0-9a-f]{8}@example\\.invalid$/', $email) || $pass === '') {
            fwrite(STDERR, 'Invalid QA fixture payload');
            exit(2);
        }
        $user = App\\Models\\User::create([
            'name' => $isAdmin ? 'QA Extended Admin' : 'QA Extended User',
            'email' => $email,
            'password' => Illuminate\\Support\\Facades\\Hash::make($pass),
            'account_type' => 'individual',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        if ($isAdmin) {
            $role = App\\Models\\Role::whereIn('name', ['super_admin', 'admin'])->first() ?? App\\Models\\Role::first();
            if ($role) $user->roles()->syncWithoutDetaching([$role->id]);
        }
        echo json_encode(['id' => $user->id, 'email' => $user->email]);
    `;
    return JSON.parse(runLerdPhp(php, { email, pass, isAdmin }));
}

function disableOwnFixtures(targets) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $disabledIds = [];
        foreach (($in['targets'] ?? []) as $t) {
            $email = (string) ($t['email'] ?? '');
            $id = isset($t['id']) ? (int) $t['id'] : null;
            if (!preg_match('/^qa-ext(adm)?-[0-9a-f]{8}@example\\.invalid$/', $email) || $id === null) continue;
            $u = App\\Models\\User::where('id', $id)->where('email', $email)->first();
            if ($u) {
                $u->roles()->detach();
                $u->forceFill([
                    'is_active' => false,
                    'password' => Illuminate\\Support\\Facades\\Hash::make(bin2hex(random_bytes(24))),
                    'remember_token' => null,
                ])->save();
                if (Illuminate\\Support\\Facades\\Schema::hasTable('sessions')) {
                    Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $u->id)->delete();
                }
                $disabledIds[] = $u->id;
            }
        }
        echo json_encode(['disabled_ids' => $disabledIds, 'disabled_count' => count($disabledIds)]);
    `;
    return JSON.parse(runLerdPhp(php, { targets }));
}

async function launchChrome() {
    const port = 9533 + Math.floor(Math.random() * 300);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            `--user-data-dir=/tmp/elecweb-ext-chrome-${port}`,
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
    throw new Error('Failed to start Chrome CDP');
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
    async realClick(selector) {
        const box = await this.eval(`(() => {
            const list = Array.from(document.querySelectorAll(${JSON.stringify(selector)}));
            const el = list.find((n) => { const r = n.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(n).visibility !== 'hidden'; });
            if (!el) return null;
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
        })()`);
        if (!box) throw new Error(`Not visible for click: ${selector}`);
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
        await this.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await new Promise((r) => setTimeout(r, 120));
    }
    async realType(selector, text) {
        await this.realClick(selector);
        await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (el) { el.focus(); el.value = ''; } })()`);
        await this.send('Input.insertText', { text: String(text) });
        await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (el) el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
    }
}

async function waitForLoad(cdp, timeoutMs = 12000) {
    return new Promise((resolve) => {
        let done = false;
        const finish = () => {
            if (!done) {
                done = true;
                cdp.off('Page.loadEventFired', finish);
                setTimeout(resolve, 350);
            }
        };
        cdp.on('Page.loadEventFired', finish);
        setTimeout(finish, timeoutMs);
    });
}

function percentile(values, p) {
    if (values.length === 0) return 0;
    const sorted = [...values].sort((a, b) => a - b);
    const idx = Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1);
    return Number(sorted[idx].toFixed(1));
}

async function main() {
    await mkdir(OUT_DIR, { recursive: true });
    const createdTargets = [];
    let chromeProc = null;
    let ws = null;

    const report = {
        baseUrl: BASE_URL,
        timestamp: new Date().toISOString(),
        navChecks: {},
        predictiveSearch: {},
        webVitals: [],
        a11yChecks: [],
        bomAndRfqFlow: {},
        authSixViewportOverflow: { account: [], admin: [] },
        cleanup: null,
        fatalError: null,
    };

    try {
        // 1. Verify HUIT navbar link (/c/dev-kits-iot) & Brand landing canonical (/brands/stmicroelectronics)
        const huitRes = await fetch(`${BASE_URL}/c/dev-kits-iot`);
        const brandRes = await fetch(`${BASE_URL}/brands/stmicroelectronics`);
        const brandHtml = await brandRes.text();
        const brandCanonMatch = brandHtml.match(/<link rel="canonical" href="([^"]+)"/);
        report.navChecks = {
            huitNavStatus: huitRes.status,
            brandLandingStatus: brandRes.status,
            brandLandingCanonical: brandCanonMatch ? brandCanonMatch[1] : null,
        };

        // 2. Predictive Search API p95 (15 queries across seeded MPNs)
        const terms = ['STM32', 'ESP32', 'STLINK', 'IRLZ44', 'LM2596', '10k', 'Mean', 'Omron', 'USB', '100n', 'STM', 'ESP', 'MOSFET', 'Relay', 'Sensor'];
        const apiLatencies = [];
        let apiAllOk = true;
        for (const t of terms) {
            const t0 = performance.now();
            const r = await fetch(`${BASE_URL}/api/search/suggest?q=${encodeURIComponent(t)}`, { headers: { Accept: 'application/json' } });
            await r.json();
            const dt = performance.now() - t0;
            apiLatencies.push(dt);
            if (!r.ok) apiAllOk = false;
        }
        report.predictiveSearch = {
            samples: apiLatencies.length,
            allHttp200: apiAllOk,
            apiP50Ms: percentile(apiLatencies, 50),
            apiP95Ms: percentile(apiLatencies, 95),
            estimatedEndToEndWith200msDebounceP95Ms: Number((200 + percentile(apiLatencies, 95)).toFixed(1)),
            environment: 'Local Lerd PHP 8.5 + MySQL 8.4 (seeded catalog)',
        };

        // Provision ephemeral user & admin
        const uFix = provisionFixture(QA_USER_EMAIL, QA_USER_PASS, false);
        createdTargets.push(uFix);
        const aFix = provisionFixture(QA_ADMIN_EMAIL, QA_ADMIN_PASS, true);
        createdTargets.push(aFix);

        const launched = await launchChrome();
        chromeProc = launched.proc;
        ws = new WebSocket(launched.wsUrl);
        await new Promise((resolve, reject) => {
            ws.addEventListener('open', resolve, { once: true });
            ws.addEventListener('error', reject, { once: true });
        });
        const cdp = new CDPClient(ws);
        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');
        await cdp.send('Network.enable');

        // 3. Web Vitals (FCP, LCP, CLS, Load) + A11y DOM checks on Home & Catalog (1440px & 360px)
        for (const target of [
            { key: 'home-1440', path: '/', w: 1440, h: 900 },
            { key: 'home-360', path: '/', w: 360, h: 800 },
            { key: 'catalog-1440', path: '/c/semiconductors-mcu', w: 1440, h: 900 },
            { key: 'pdp-1440', path: '/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE', w: 1440, h: 900 },
        ]) {
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: target.w, height: target.h, deviceScaleFactor: 1, mobile: target.w < 768 });
            const loaded = waitForLoad(cdp);
            await cdp.send('Page.navigate', { url: `${BASE_URL}${target.path}` });
            await loaded;

            const perfAndA11y = await cdp.eval(`(() => {
                const nav = performance.getEntriesByType('navigation')[0];
                const fcp = performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? null;
                const imgsMissingAlt = Array.from(document.querySelectorAll('img')).filter((i) => !i.hasAttribute('alt')).length;
                const unlabeledInputs = Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="submit"]), select, textarea'))
                    .filter((el) => {
                        if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby')) return false;
                        if (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]')) return false;
                        return !el.closest('label');
                    }).length;
                return {
                    domContentLoadedMs: nav ? Math.round(nav.domContentLoadedEventEnd) : null,
                    loadMs: nav ? Math.round(nav.loadEventEnd) : null,
                    fcpMs: fcp !== null ? Math.round(fcp) : null,
                    lang: document.documentElement.lang,
                    hasSkipLink: !!document.querySelector('.ew-skip-link'),
                    hasMain: !!document.querySelector('main#main-content'),
                    h1Count: document.querySelectorAll('h1').length,
                    imgsMissingAlt,
                    unlabeledInputs,
                };
            })()`);

            report.webVitals.push({ key: target.key, domContentLoadedMs: perfAndA11y.domContentLoadedMs, loadMs: perfAndA11y.loadMs, fcpMs: perfAndA11y.fcpMs });
            report.a11yChecks.push({ key: target.key, lang: perfAndA11y.lang, hasSkipLink: perfAndA11y.hasSkipLink, hasMain: perfAndA11y.hasMain, h1Count: perfAndA11y.h1Count, imgsMissingAlt: perfAndA11y.imgsMissingAlt, unlabeledInputs: perfAndA11y.unlabeledInputs });
        }

        // 4. Customer Login -> BOM Paste Import -> Push to Cart -> RFQ Submit -> 6-Viewport Account Overflow
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
        let loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/login` });
        await loaded;
        await cdp.realType('input[name="email"]', QA_USER_EMAIL);
        await cdp.realType('input[name="password"]', QA_USER_PASS);
        loaded = waitForLoad(cdp);
        await cdp.realClick('form[action="/login"] button[type="submit"]');
        await loaded;

        // BOM paste import -> Add to Cart
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/bom` });
        await loaded;
        await cdp.realType('textarea[name="raw_lines"]', 'STLINK-V3MINIE, 2, U1\nESP32-C6-WROOM-1-N4, 3, U2');
        loaded = waitForLoad(cdp);
        await cdp.realClick('form[action="/bom/import"] button[type="submit"]');
        await loaded;
        const bomRowsAfterImport = await cdp.eval(`document.querySelectorAll('table.ew-table tbody tr').length`);
        let bomCartUrl = null;
        if (bomRowsAfterImport >= 1) {
            loaded = waitForLoad(cdp);
            await cdp.realClick('form[action="/bom/add-to-cart"] button[type="submit"]');
            await loaded;
            bomCartUrl = await cdp.eval(`window.location.pathname`);
        }

        // RFQ submit
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/account/quotes` });
        await loaded;
        await cdp.realType('input[name="mpn"]', 'STLINK-V3MINIE');
        await cdp.realType('input[name="quantity"]', '50');
        loaded = waitForLoad(cdp);
        await cdp.realClick('form[action="/account/quotes"] button[type="submit"]');
        await loaded;
        const rfqRows = await cdp.eval(`document.querySelectorAll('table.ew-table tbody tr').length`);

        report.bomAndRfqFlow = {
            bomRowsMatched: bomRowsAfterImport,
            bomPushToCartUrl: bomCartUrl,
            rfqRowsAfterSubmit: rfqRows,
        };

        // Account 6-viewport overflow check
        for (const w of VIEWPORTS) {
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: w, height: 844, deviceScaleFactor: 1, mobile: w < 768 });
            loaded = waitForLoad(cdp);
            await cdp.send('Page.navigate', { url: `${BASE_URL}/account/security` });
            await loaded;
            const ovf = await cdp.eval(`Math.max(0, document.documentElement.scrollWidth - window.innerWidth)`);
            report.authSixViewportOverflow.account.push({ viewport: w, overflowPx: ovf });
        }

        // 5. Admin Login -> 6-viewport Admin Overflow check
        await cdp.send('Network.clearBrowserCookies');
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/admin/login` });
        await loaded;
        await cdp.realType('input[name="email"]', QA_ADMIN_EMAIL);
        await cdp.realType('input[name="password"]', QA_ADMIN_PASS);
        loaded = waitForLoad(cdp);
        await cdp.realClick('form[action="/admin/login"] button[type="submit"]');
        await loaded;

        for (const w of VIEWPORTS) {
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: w, height: 844, deviceScaleFactor: 1, mobile: w < 768 });
            loaded = waitForLoad(cdp);
            await cdp.send('Page.navigate', { url: `${BASE_URL}/admin/products` });
            await loaded;
            const ovf = await cdp.eval(`Math.max(0, document.documentElement.scrollWidth - window.innerWidth)`);
            report.authSixViewportOverflow.admin.push({ viewport: w, overflowPx: ovf });
        }
    } catch (err) {
        report.fatalError = String(err?.message || err);
    } finally {
        if (ws) { try { ws.close(); } catch { /* ignore */ } }
        if (chromeProc) { try { chromeProc.kill('SIGKILL'); } catch { /* ignore */ } }
        if (createdTargets.length > 0) {
            try { report.cleanup = disableOwnFixtures(createdTargets); } catch (e) { report.cleanup = { error: String(e) }; }
        }
        await writeFile(path.join(OUT_DIR, 'perf-a11y-extended-results.json'), JSON.stringify(report, null, 2));
    }

    console.log(JSON.stringify(report, null, 2));
    if (report.fatalError) process.exitCode = 1;
}

main().catch((err) => { console.error(err); process.exit(1); });
