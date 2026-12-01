/**
 * ElecWeb HUIT — Reproducible Authenticated Browser E2E QA (CDP + Real Input)
 *
 * Security & Fixture Hygiene:
 *   - Creates ephemeral fixture users `qa-user-<rand>@example.invalid` and
 *     `qa-admin-<rand>@example.invalid` with CSPRNG passwords kept strictly in memory
 *     (never logged, never written to disk, never hardcoded).
 *   - Never touches, modifies, or deletes any existing DB records or users.
 *   - `try / finally` wraps provisioning, Chrome launch, and all test steps:
 *     always disables ONLY the exact fixture user(s) created by THIS run
 *     (exact email + exact ID), detaches their roles, revokes their sessions,
 *     and persists `e2e-auth-results.json` (including failure details).
 *
 * Usage:
 *   node scripts/qa/browser-e2e-auth.mjs [BASE_URL]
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
const QA_USER_EMAIL = `qa-user-${RAND}@example.invalid`;
const QA_ADMIN_EMAIL = `qa-admin-${RAND}@example.invalid`;
const QA_USER_PASS = `QaU!${randomBytes(12).toString('base64url')}9a`;
const QA_ADMIN_PASS = `QaA!${randomBytes(12).toString('base64url')}9z`;

function runLerdPhp(phpCode, stdinPayload = null) {
    return execFileSync('lerd', ['php', '-r', phpCode], {
        cwd: REPO_ROOT,
        input: stdinPayload !== null ? JSON.stringify(stdinPayload) : undefined,
        encoding: 'utf8',
        stdio: ['pipe', 'pipe', 'pipe'],
    }).trim();
}

function provisionQaAdmin() {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $email = (string) ($in['email'] ?? '');
        $pass = (string) ($in['pass'] ?? '');
        if (!preg_match('/^qa-admin-[0-9a-f]{8}@example\\.invalid$/', $email) || $pass === '') {
            fwrite(STDERR, 'Invalid QA admin fixture payload');
            exit(2);
        }
        if (App\\Models\\User::where('email', $email)->exists()) {
            fwrite(STDERR, 'Fixture email collision');
            exit(3);
        }
        $user = App\\Models\\User::create([
            'name' => 'QA Ephemeral Admin',
            'email' => $email,
            'password' => Illuminate\\Support\\Facades\\Hash::make($pass),
            'account_type' => 'individual',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $role = App\\Models\\Role::whereIn('name', ['super_admin', 'admin'])->first()
            ?? App\\Models\\Role::first();
        if ($role) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        }
        echo json_encode(['id' => $user->id, 'email' => $user->email, 'role' => $role?->name ?? null]);
    `;
    return JSON.parse(runLerdPhp(php, { email: QA_ADMIN_EMAIL, pass: QA_ADMIN_PASS }));
}

/**
 * Disables ONLY the exact fixture users created in THIS run (verified by exact email & optional ID).
 */
function disableOwnRunFixtures(targets) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $targets = is_array($in['targets'] ?? null) ? $in['targets'] : [];
        $disabledIds = [];
        foreach ($targets as $t) {
            $email = (string) ($t['email'] ?? '');
            $expectedId = isset($t['id']) ? (int) $t['id'] : null;
            if (!preg_match('/^qa-(user|admin)-[0-9a-f]{8}@example\\.invalid$/', $email)) {
                continue;
            }
            $query = App\\Models\\User::where('email', $email);
            if ($expectedId !== null) {
                $query->where('id', $expectedId);
            }
            $u = $query->first();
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
    const port = 9433 + Math.floor(Math.random() * 400);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            `--user-data-dir=/tmp/elecweb-e2e-chrome-${port}`,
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
            // wait
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    proc.kill('SIGKILL');
    throw new Error('Failed to start headless Chrome CDP');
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
            const el = list.find((node) => {
                const r = node.getBoundingClientRect();
                return r.width > 0 && r.height > 0 && getComputedStyle(node).visibility !== 'hidden';
            });
            if (!el) return null;
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
        })()`);
        if (!box || box.w === 0 || box.h === 0) throw new Error(`Element not visible for realClick: ${selector}`);
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
        await this.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await new Promise((r) => setTimeout(r, 150));
    }

    async realType(selector, text) {
        await this.realClick(selector);
        await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (el) { el.focus(); el.value = ''; } })()`);
        await this.send('Input.insertText', { text: String(text) });
        await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); if (el) el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
    }

    async realKey(key) {
        const map = {
            Tab: { key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 },
            Escape: { key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 },
        };
        const def = map[key] || { key, code: key, windowsVirtualKeyCode: 0 };
        await this.send('Input.dispatchKeyEvent', { type: 'keyDown', ...def });
        await this.send('Input.dispatchKeyEvent', { type: 'keyUp', ...def });
        await new Promise((r) => setTimeout(r, 80));
    }
}

async function waitForLoad(cdp, timeoutMs = 12000) {
    return new Promise((resolve) => {
        let done = false;
        const finish = () => {
            if (!done) {
                done = true;
                cdp.off('Page.loadEventFired', finish);
                setTimeout(resolve, 300);
            }
        };
        cdp.on('Page.loadEventFired', finish);
        setTimeout(finish, timeoutMs);
    });
}

async function auditRoute(cdp, urlPath, vp, shotName = null) {
    let mainStatus = null;
    const consoleErrors = [];
    const failedAssets = [];

    const onResp = (p) => {
        if (p.type === 'Document' && p.response) mainStatus = p.response.status;
        if (p.response && p.response.status >= 400) failedAssets.push(`${p.response.status} ${p.response.url}`);
    };
    const onConsole = (p) => {
        if (p.type === 'error') consoleErrors.push((p.args || []).map((a) => a.value ?? a.description ?? '').join(' '));
    };
    const onExc = (p) => consoleErrors.push(p.exceptionDetails?.exception?.description || 'Exception');

    cdp.on('Network.responseReceived', onResp);
    cdp.on('Runtime.consoleAPICalled', onConsole);
    cdp.on('Runtime.exceptionThrown', onExc);

    try {
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: vp.w, height: vp.h, deviceScaleFactor: 1, mobile: vp.w < 768 });
        const loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}${urlPath}` });
        await loaded;

        const metrics = await cdp.eval(`(() => ({
            finalUrl: window.location.pathname + window.location.search,
            overflowPx: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
            h1Count: document.querySelectorAll('h1').length,
            title: document.title,
        }))()`);

        if (shotName) {
            const shot = await cdp.send('Page.captureScreenshot', { format: 'png' });
            await writeFile(path.join(OUT_DIR, shotName), Buffer.from(shot.data, 'base64'));
        }

        return { path: urlPath, viewport: vp.w, httpStatus: mainStatus, ...metrics, consoleErrors, failedAssets };
    } finally {
        cdp.off('Network.responseReceived', onResp);
        cdp.off('Runtime.consoleAPICalled', onConsole);
        cdp.off('Runtime.exceptionThrown', onExc);
    }
}

async function main() {
    await mkdir(OUT_DIR, { recursive: true });

    const createdTargets = [];
    let chromeProc = null;
    let ws = null;

    const summary = {
        baseUrl: BASE_URL,
        timestamp: new Date().toISOString(),
        fixtureEmails: [QA_USER_EMAIL, QA_ADMIN_EMAIL],
        adminProvision: null,
        assertions: {
            customerRegistered: false,
            cartPopulated: false,
            checkoutStep1Passed: false,
            checkoutStep2Passed: false,
            orderCreated: false,
            accountAll9Http200ZeroOverflow: false,
            adminLoggedIn: false,
            adminAll9ModulesHttp200ZeroOverflow: false,
            mobileAdminDrawerRealInput: false,
        },
        overallPass: false,
        customerFlow: {},
        accountPages: [],
        adminFlow: {},
        adminPages: [],
        cleanup: null,
        fatalError: null,
    };

    try {
        // Provision own ephemeral QA admin fixture inside try so finally always cleans up
        summary.adminProvision = provisionQaAdmin();
        createdTargets.push({ id: summary.adminProvision.id, email: QA_ADMIN_EMAIL });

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

        // === 1. CUSTOMER REGISTER -> CART -> CHECKOUT 3 STEPS -> ACCOUNT 9 MENUS ===
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 800, deviceScaleFactor: 1, mobile: false });
        let loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/register` });
        await loaded;

        // Track QA_USER_EMAIL for cleanup even if redirect happens partially
        createdTargets.push({ email: QA_USER_EMAIL });

        await cdp.realType('input[name="name"]', 'QA Ephemeral Customer');
        await cdp.realType('input[name="phone"]', '0901234567');
        await cdp.realType('input[name="email"]', QA_USER_EMAIL);
        await cdp.realType('input[name="password"]', QA_USER_PASS);
        await cdp.realType('input[name="password_confirmation"]', QA_USER_PASS);
        await cdp.realClick('input[name="terms"]');
        loaded = waitForLoad(cdp);
        await cdp.realClick('form[action="/register"] button[type="submit"]');
        await loaded;

        summary.customerFlow.afterRegisterUrl = await cdp.eval(`window.location.pathname`);
        summary.assertions.customerRegistered = summary.customerFlow.afterRegisterUrl !== '/register';

        // Add seeded product to cart via real click on PDP
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE` });
        await loaded;
        loaded = waitForLoad(cdp);
        await cdp.realClick('aside[data-pdp-buybox] form[action="/cart/items"] button[type="submit"]');
        await loaded;
        summary.customerFlow.afterAddToCartUrl = await cdp.eval(`window.location.pathname`);

        // Audit populated Cart at 1280px and 390px
        summary.customerFlow.cartDesktop = await auditRoute(cdp, '/cart', { w: 1280, h: 800 }, 'e2e-cart-populated-1280.png');
        const cartRowCount = await cdp.eval(`document.querySelectorAll('table.ew-table tbody tr').length`);
        summary.customerFlow.cartRowCount = cartRowCount;
        summary.assertions.cartPopulated = summary.customerFlow.cartDesktop.httpStatus === 200 && cartRowCount >= 1;

        summary.customerFlow.cartMobile = await auditRoute(cdp, '/cart', { w: 390, h: 844 }, 'e2e-cart-populated-390.png');

        // Checkout Step 1 -> Step 2 -> Step 3 -> Order
        summary.customerFlow.checkoutStep1 = await auditRoute(cdp, '/checkout?step=1', { w: 1280, h: 800 }, 'e2e-checkout-step1-1280.png');
        if (summary.customerFlow.checkoutStep1.httpStatus === 200 && summary.customerFlow.checkoutStep1.finalUrl.startsWith('/checkout')) {
            await cdp.realType('input[name="address_name"]', 'QA Ephemeral Customer');
            await cdp.realType('input[name="address_phone"]', '0901234567');
            await cdp.realType('input[name="address_email"]', QA_USER_EMAIL);
            await cdp.realType('input[name="province"]', 'TP. Hồ Chí Minh');
            await cdp.realType('input[name="district"]', 'Tân Phú');
            await cdp.realType('input[name="ward"]', 'Tây Thạnh');
            await cdp.realType('input[name="address_line1"]', '140 Lê Trọng Tấn (QA Fixture)');
            loaded = waitForLoad(cdp);
            await cdp.realClick('form[action="/checkout/details"] button[type="submit"]');
            await loaded;
            summary.customerFlow.afterStep1Url = await cdp.eval(`window.location.pathname + window.location.search`);
            summary.assertions.checkoutStep1Passed = summary.customerFlow.afterStep1Url.includes('step=2');

            if (summary.assertions.checkoutStep1Passed) {
                const shot2 = await cdp.send('Page.captureScreenshot', { format: 'png' });
                await writeFile(path.join(OUT_DIR, 'e2e-checkout-step2-1280.png'), Buffer.from(shot2.data, 'base64'));
                loaded = waitForLoad(cdp);
                await cdp.realClick('form[action="/checkout/details"] button[type="submit"]');
                await loaded;
                summary.customerFlow.afterStep2Url = await cdp.eval(`window.location.pathname + window.location.search`);
                summary.assertions.checkoutStep2Passed = summary.customerFlow.afterStep2Url.includes('step=3');
            }

            if (summary.assertions.checkoutStep2Passed) {
                const shot3 = await cdp.send('Page.captureScreenshot', { format: 'png' });
                await writeFile(path.join(OUT_DIR, 'e2e-checkout-step3-1280.png'), Buffer.from(shot3.data, 'base64'));
                loaded = waitForLoad(cdp);
                await cdp.realClick('form[action="/checkout/order"] button[type="submit"]');
                await loaded;
                summary.customerFlow.afterOrderUrl = await cdp.eval(`window.location.pathname`);
                summary.assertions.orderCreated = summary.customerFlow.afterOrderUrl.startsWith('/order-confirmation/');
                const shot4 = await cdp.send('Page.captureScreenshot', { format: 'png' });
                await writeFile(path.join(OUT_DIR, 'e2e-order-confirmation-1280.png'), Buffer.from(shot4.data, 'base64'));
            }
        }

        // Audit all 9 Account Menus
        const accountRoutes = [
            { path: '/account', shot1280: 'e2e-account-overview-1280.png', shot360: 'e2e-account-overview-360.png' },
            { path: '/account/profile' },
            { path: '/account/orders' },
            { path: '/account/boms' },
            { path: '/account/quotes' },
            { path: '/account/addresses' },
            { path: '/account/watchlist' },
            { path: '/account/rma' },
            { path: '/account/security' },
        ];
        for (const r of accountRoutes) {
            summary.accountPages.push(await auditRoute(cdp, r.path, { w: 1280, h: 800 }, r.shot1280 || null));
            if (r.shot360) {
                summary.accountPages.push(await auditRoute(cdp, r.path, { w: 360, h: 800 }, r.shot360));
            }
        }
        summary.assertions.accountAll9Http200ZeroOverflow = summary.accountPages.length >= 9 &&
            summary.accountPages.every((p) => p.httpStatus === 200 && p.overflowPx === 0 && p.finalUrl.startsWith('/account'));

        // === 2. ADMIN LOGIN & ALL 9 ADMIN MODULES ===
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
        summary.adminFlow.afterLoginUrl = await cdp.eval(`window.location.pathname`);
        summary.assertions.adminLoggedIn = summary.adminFlow.afterLoginUrl.startsWith('/admin') && summary.adminFlow.afterLoginUrl !== '/admin/login';

        const adminRoutes = [
            { path: '/admin', shot1280: 'e2e-admin-dashboard-1280.png', shot360: 'e2e-admin-dashboard-360.png' },
            { path: '/admin/products' },
            { path: '/admin/categories' },
            { path: '/admin/inventory' },
            { path: '/admin/orders', shot1280: 'e2e-admin-orders-1280.png' },
            { path: '/admin/quotes' },
            { path: '/admin/rma' },
            { path: '/admin/customers' },
            { path: '/admin/promotions' },
            { path: '/admin/roles' },
            { path: '/admin/audit-logs' },
        ];
        for (const r of adminRoutes) {
            summary.adminPages.push(await auditRoute(cdp, r.path, { w: 1280, h: 800 }, r.shot1280 || null));
            if (r.shot360) {
                summary.adminPages.push(await auditRoute(cdp, r.path, { w: 360, h: 800 }, r.shot360));
                if (summary.assertions.adminLoggedIn) {
                    await cdp.realClick('[data-drawer-open="ew-admin-drawer"]');
                    const opened = await cdp.eval(`!document.getElementById('ew-admin-drawer').classList.contains('hidden')`);
                    await cdp.realKey('Escape');
                    const closed = await cdp.eval(`document.getElementById('ew-admin-drawer').classList.contains('hidden')`);
                    summary.assertions.mobileAdminDrawerRealInput = Boolean(opened && closed);
                }
            }
        }
        summary.assertions.adminAll9ModulesHttp200ZeroOverflow = summary.adminPages.length >= 11 &&
            summary.adminPages.every((p) => p.httpStatus === 200 && p.overflowPx === 0 && p.finalUrl.startsWith('/admin') && p.finalUrl !== '/admin/login');
    } catch (err) {
        summary.fatalError = String(err?.message || err);
    } finally {
        if (ws) {
            try { ws.close(); } catch { /* ignore */ }
        }
        if (chromeProc) {
            try { chromeProc.kill('SIGKILL'); } catch { /* ignore */ }
        }
        if (createdTargets.length > 0) {
            try {
                summary.cleanup = disableOwnRunFixtures(createdTargets);
            } catch (cleanupErr) {
                summary.cleanup = { error: String(cleanupErr?.message || cleanupErr) };
            }
        }
        summary.overallPass = summary.fatalError === null && Object.values(summary.assertions).every(Boolean);
        await writeFile(path.join(OUT_DIR, 'e2e-auth-results.json'), JSON.stringify(summary, null, 2));
    }

    console.log(JSON.stringify({
        overallPass: summary.overallPass,
        fatalError: summary.fatalError,
        assertions: summary.assertions,
        customerFlow: {
            afterRegisterUrl: summary.customerFlow.afterRegisterUrl,
            afterAddToCartUrl: summary.customerFlow.afterAddToCartUrl,
            cartRowCount: summary.customerFlow.cartRowCount,
            afterStep1Url: summary.customerFlow.afterStep1Url,
            afterStep2Url: summary.customerFlow.afterStep2Url,
            afterOrderUrl: summary.customerFlow.afterOrderUrl,
        },
        accountSummary: summary.accountPages.map((p) => `${p.path}@${p.viewport} -> ${p.httpStatus} (${p.finalUrl}) ovf=${p.overflowPx}`),
        adminSummary: summary.adminPages.map((p) => `${p.path}@${p.viewport} -> ${p.httpStatus} (${p.finalUrl}) ovf=${p.overflowPx}`),
        cleanup: summary.cleanup,
    }, null, 2));

    if (!summary.overallPass) {
        process.exitCode = 1;
    }
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
