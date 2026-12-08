/**
 * ElecWeb HUIT — Phase 8 & Phase 9 Extended Verification (Real Headless Chrome CDP)
 *
 * Part A (P8-04): Full 6-Viewport Matrix (360, 390, 768, 1024, 1280, 1440) across ALL
 *   Account (9 menus) + Admin (13 modules) routes = 22 * 6 = 132 checks.
 *   Output: docs/verification/browser/account-admin-6viewport-results.json
 *
 * Part B (P8-03, P9-05, P9-07, P9-10): Extended E2E Flows:
 *   1. PDP Related Slider (P9-07): 8..12 cards, distinct from cross-refs, Next/Prev scroll, 0 overflow @ 360 & 1440
 *   2. VN 2026 2-level Address Selector (P9-10): 34 provinces API, accent-insensitive search, province change resets ward,
 *      submit without district on /account/addresses, Checkout Step 1 2-level selector
 *   3. Admin CMS Carousel -> Storefront Home (P9-05): publish hero_banner -> verify on / -> delete -> verify fallback 3 curated slides
 *   4. Core Commerce & Backoffice E2E (P8-03):
 *      - Cart -> Checkout 3 steps (VietQR) -> Signed HMAC payment webhook -> Admin Picking List (200) -> Fulfill to shipped -> delivered
 *      - Cart -> POST /account/quotes/from-cart (cart preserved!) -> Admin /admin/quotes pricing -> Customer convert to order
 *      - Admin /admin/customers credit limit update (PATCH /admin/customers/{id}/credit)
 *      - Delivered order -> Customer submits RMA -> Admin /admin/rma multi-step transitions (under_review -> approved_awaiting_return -> item_received -> inspected) & resolve
 *   Output: docs/verification/browser/phase8-9-e2e-results.json
 *
 * Hygiene:
 *   - Never touches `elecweb_huit_testing` (hits live `http://elecweb-huit.test` only).
 *   - Provisions ephemeral `qa-p89-user-<rand>@example.invalid` & `qa-p89-admin-<rand>@example.invalid` with in-memory CSPRNG passwords.
 *   - Cleans up ALL temporary test users, CMS banners, orders, RFQs, RMAs, addresses, credit accounts, and restores touched inventory balances in `finally`.
 *
 * Usage:
 *   node scripts/qa/phase8-9-extended-qa.mjs [BASE_URL]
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
const QA_USER_EMAIL = `qa-p89-user-${RAND}@example.invalid`;
const QA_ADMIN_EMAIL = `qa-p89-admin-${RAND}@example.invalid`;
const QA_USER_PASS = `QaU!${randomBytes(12).toString('base64url')}8u`;
const QA_ADMIN_PASS = `QaA!${randomBytes(12).toString('base64url')}8a`;

const VIEWPORTS = [
    { w: 360, h: 800 },
    { w: 390, h: 844 },
    { w: 768, h: 1024 },
    { w: 1024, h: 768 },
    { w: 1280, h: 800 },
    { w: 1440, h: 900 },
];

const ACCOUNT_ROUTES = [
    '/account',
    '/account/profile',
    '/account/orders',
    '/account/boms',
    '/account/quotes',
    '/account/addresses',
    '/account/watchlist',
    '/account/rma',
    '/account/security',
];

const ADMIN_ROUTES = [
    '/admin',
    '/admin/products',
    '/admin/categories',
    '/admin/inventory',
    '/admin/orders',
    '/admin/quotes',
    '/admin/rma',
    '/admin/customers',
    '/admin/promotions',
    '/admin/cms',
    '/admin/roles',
    '/admin/settings',
    '/admin/audit-logs',
];

function runLerdPhp(phpCode, stdinPayload = null) {
    return execFileSync('lerd', ['php', '-r', phpCode], {
        cwd: REPO_ROOT,
        input: stdinPayload !== null ? JSON.stringify(stdinPayload) : undefined,
        encoding: 'utf8',
        stdio: ['pipe', 'pipe', 'pipe'],
    }).trim();
}

function provisionFixtures() {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $userEmail = (string) ($in['userEmail'] ?? '');
        $userPass = (string) ($in['userPass'] ?? '');
        $adminEmail = (string) ($in['adminEmail'] ?? '');
        $adminPass = (string) ($in['adminPass'] ?? '');
        if (!preg_match('/^qa-p89-user-[0-9a-f]{8}@example\\.invalid$/', $userEmail) ||
            !preg_match('/^qa-p89-admin-[0-9a-f]{8}@example\\.invalid$/', $adminEmail)) {
            fwrite(STDERR, 'Invalid fixture email');
            exit(2);
        }
        $user = App\\Models\\User::create([
            'name' => 'QA P89 Customer',
            'email' => $userEmail,
            'phone' => '0901234567',
            'password' => Illuminate\\Support\\Facades\\Hash::make($userPass),
            'account_type' => 'b2b',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user->forceFill([
            'b2b_verified_at' => now(),
            'email_verified_at' => now(),
            'is_active' => true,
        ])->save();
        $admin = App\\Models\\User::create([
            'name' => 'QA P89 SuperAdmin',
            'email' => $adminEmail,
            'password' => Illuminate\\Support\\Facades\\Hash::make($adminPass),
            'account_type' => 'individual',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $role = App\\Models\\Role::where('name', 'super_admin')->first()
            ?? App\\Models\\Role::where('name', 'admin')->first()
            ?? App\\Models\\Role::first();
        if ($role) {
            $admin->roles()->syncWithoutDetaching([$role->id]);
        }
        // Snapshot STM32F103C8T6 inventory balance so cleanup restores exact live demo stock
        $product = App\\Models\\Product::with(['brand', 'crossReferences', 'inventoryBalance'])
            ->where('mpn', 'STM32F103C8T6')->first()
            ?? App\\Models\\Product::with(['brand', 'crossReferences', 'inventoryBalance'])
                ->where('is_active', true)->first();
        $inv = $product?->inventoryBalance;
        echo json_encode([
            'userId' => $user->id,
            'adminId' => $admin->id,
            'adminRole' => $role?->name ?? null,
            'pdpPath' => '/p/' . rawurlencode((string) ($product->brand->slug ?? 'generic')) . '/' . rawurlencode((string) $product->mpn) . '/' . rawurlencode((string) $product->elecweb_sku),
            'productId' => $product->id,
            'invSnapshot' => $inv ? [
                'product_id' => $inv->product_id,
                'on_hand' => (int) $inv->on_hand,
                'reserved' => (int) $inv->reserved,
            ] : null,
        ]);
    `;
    return JSON.parse(runLerdPhp(php, {
        userEmail: QA_USER_EMAIL,
        userPass: QA_USER_PASS,
        adminEmail: QA_ADMIN_EMAIL,
        adminPass: QA_ADMIN_PASS,
    }));
}

function signVietQrWebhook(orderCode) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $order = App\\Models\\Order::where('order_code', (string) ($in['orderCode'] ?? ''))->firstOrFail();
        $gw = new App\\Services\\Payments\\VietQrGateway();
        $payload = [
            'order_code' => $order->order_code,
            'gateway_transaction_id' => 'VQR-QA-' . bin2hex(random_bytes(4)),
            'amount' => number_format((float) $order->grand_total, 2, '.', ''),
            'currency' => (string) ($order->currency ?? 'VND'),
            'status' => 'succeeded',
        ];
        $sig = $gw->signPayload($payload);
        echo json_encode(['orderId' => $order->id, 'payload' => $payload, 'signature' => $sig]);
    `;
    return JSON.parse(runLerdPhp(php, { orderCode }));
}

function cleanupRunData({ userId, adminId, cmsSlug, invSnapshot }) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true) ?: [];
        $userId = (int) ($in['userId'] ?? 0);
        $adminId = (int) ($in['adminId'] ?? 0);
        $cmsSlug = (string) ($in['cmsSlug'] ?? '');
        $invSnapshot = $in['invSnapshot'] ?? null;

        $stats = ['ordersDeleted' => 0, 'rfqsDeleted' => 0, 'rmasDeleted' => 0, 'cmsDeleted' => 0, 'addressesDeleted' => 0, 'usersDeleted' => 0];

        if ($cmsSlug !== '') {
            $stats['cmsDeleted'] = Illuminate\\Support\\Facades\\DB::table('cms_contents')->where('slug', $cmsSlug)->delete();
        }

        if ($userId > 0) {
            $user = App\\Models\\User::find($userId);
            if ($user && preg_match('/^qa-p89-user-[0-9a-f]{8}@example\\.invalid$/', $user->email)) {
                $rmaIds = Illuminate\\Support\\Facades\\DB::table('rmas')->where('user_id', $userId)->pluck('id')->all();
                if ($rmaIds) {
                    Illuminate\\Support\\Facades\\DB::table('rma_items')->whereIn('rma_id', $rmaIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('stock_ledger')->where('reference_type', 'rma')->whereIn('reference_id', $rmaIds)->delete();
                    $stats['rmasDeleted'] = Illuminate\\Support\\Facades\\DB::table('rmas')->whereIn('id', $rmaIds)->delete();
                }

                $rfqIds = Illuminate\\Support\\Facades\\DB::table('rfqs')->where('user_id', $userId)->pluck('id')->all();
                if ($rfqIds) {
                    Illuminate\\Support\\Facades\\DB::table('rfqs')->whereIn('id', $rfqIds)->update(['converted_order_id' => null]);
                    Illuminate\\Support\\Facades\\DB::table('rfq_items')->whereIn('rfq_id', $rfqIds)->delete();
                    $stats['rfqsDeleted'] = Illuminate\\Support\\Facades\\DB::table('rfqs')->whereIn('id', $rfqIds)->delete();
                }

                $orderIds = Illuminate\\Support\\Facades\\DB::table('orders')->where('user_id', $userId)->pluck('id')->all();
                if ($orderIds) {
                    Illuminate\\Support\\Facades\\DB::table('payments')->whereIn('order_id', $orderIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('order_status_history')->whereIn('order_id', $orderIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('stock_reservations')->whereIn('order_id', $orderIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('stock_ledger')->whereIn('reference_id', $orderIds)->delete();
                    $stats['ordersDeleted'] = Illuminate\\Support\\Facades\\DB::table('orders')->whereIn('id', $orderIds)->delete();
                }

                $cartIds = Illuminate\\Support\\Facades\\DB::table('carts')->where('user_id', $userId)->pluck('id')->all();
                if ($cartIds) {
                    Illuminate\\Support\\Facades\\DB::table('cart_items')->whereIn('cart_id', $cartIds)->delete();
                    Illuminate\\Support\\Facades\\DB::table('carts')->whereIn('id', $cartIds)->delete();
                }

                $stats['addressesDeleted'] = Illuminate\\Support\\Facades\\DB::table('addresses')->where('user_id', $userId)->delete();
                Illuminate\\Support\\Facades\\DB::table('vat_profiles')->where('user_id', $userId)->delete();
                Illuminate\\Support\\Facades\\DB::table('credit_accounts')->where('user_id', $userId)->delete();
                Illuminate\\Support\\Facades\\DB::table('audit_logs')->where('actor_id', $userId)->delete();
                if (Illuminate\\Support\\Facades\\Schema::hasTable('sessions')) {
                    Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $userId)->delete();
                }
                $user->roles()->detach();
                $user->delete();
                $stats['usersDeleted']++;
            }
        }

        if ($adminId > 0) {
            $admin = App\\Models\\User::find($adminId);
            if ($admin && preg_match('/^qa-p89-admin-[0-9a-f]{8}@example\\.invalid$/', $admin->email)) {
                $admin->roles()->detach();
                Illuminate\\Support\\Facades\\DB::table('audit_logs')->where('actor_id', $adminId)->delete();
                if (Illuminate\\Support\\Facades\\Schema::hasTable('sessions')) {
                    Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $adminId)->delete();
                }
                $admin->delete();
                $stats['usersDeleted']++;
            }
        }

        if (is_array($invSnapshot) && isset($invSnapshot['product_id'])) {
            Illuminate\\Support\\Facades\\DB::table('inventory_balances')
                ->where('product_id', (int) $invSnapshot['product_id'])
                ->update([
                    'on_hand' => (int) $invSnapshot['on_hand'],
                    'reserved' => (int) $invSnapshot['reserved'],
                ]);
        }

        echo json_encode($stats);
    `;
    return JSON.parse(runLerdPhp(php, { userId, adminId, cmsSlug, invSnapshot }));
}

async function launchChrome() {
    const port = 9733 + Math.floor(Math.random() * 200);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            `--user-data-dir=/tmp/elecweb-p89-chrome-${port}`,
            'about:blank',
        ],
        { stdio: ['ignore', 'pipe', 'pipe'] }
    );
    const deadline = Date.now() + 15000;
    while (Date.now() < deadline) {
        try {
            const res = await fetch(`http://127.0.0.1:${port}/json/version`);
            if (res.ok) {
                const info = await res.json();
                if (info.webSocketDebuggerUrl) return { proc, port, wsUrl: info.webSocketDebuggerUrl };
            }
        } catch {
            // wait
        }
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
        if (res.exceptionDetails) {
            throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text || 'Eval error');
        }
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
        await new Promise((r) => setTimeout(r, 100));
    }
}

async function connectTarget(wsUrl, isBrowser = false) {
    const ws = new WebSocket(wsUrl);
    await new Promise((resolve, reject) => {
        ws.addEventListener('open', resolve, { once: true });
        ws.addEventListener('error', reject, { once: true });
    });
    const cdp = new CDPClient(ws);
    if (!isBrowser) {
        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');
        await cdp.send('Network.enable');
        await cdp.send('Network.setCacheDisabled', { cacheDisabled: true });
    }
    return { ws, cdp };
}

async function waitForLoad(cdp, timeoutMs = 12000) {
    return new Promise((resolve) => {
        let done = false;
        const finish = () => {
            if (!done) {
                done = true;
                cdp.off('Page.loadEventFired', finish);
                setTimeout(resolve, 250);
            }
        };
        cdp.on('Page.loadEventFired', finish);
        setTimeout(finish, timeoutMs);
    });
}

async function navigate(cdp, urlPath, vp = { w: 1280, h: 800 }) {
    await cdp.send('Emulation.setDeviceMetricsOverride', {
        width: vp.w,
        height: vp.h,
        deviceScaleFactor: 1,
        mobile: vp.w < 768,
    });
    const loaded = waitForLoad(cdp);
    await cdp.send('Page.navigate', { url: `${BASE_URL}${urlPath}` });
    await loaded;
}

async function auditRoute(cdp, urlPath, vp) {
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
        await navigate(cdp, urlPath, vp);
        const metrics = await cdp.eval(`(() => {
            const imgs = Array.from(document.querySelectorAll('img')).filter(img => {
                const s = getComputedStyle(img);
                return s.display !== 'none' && s.visibility !== 'hidden' && img.getAttribute('src');
            });
            const brokenImages = imgs.filter(img => !img.complete || img.naturalWidth === 0).map(img => img.getAttribute('src'));
            return {
                finalUrl: window.location.pathname + window.location.search,
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
                overflowX: document.documentElement.scrollWidth > window.innerWidth,
                overflowPx: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
                h1Count: document.querySelectorAll('h1').length,
                brokenImages,
            };
        })()`);
        return {
            path: urlPath,
            viewport: vp.w,
            httpStatus: mainStatus,
            finalUrl: metrics.finalUrl,
            overflowX: metrics.overflowX,
            overflowPx: metrics.overflowPx,
            h1Count: metrics.h1Count,
            consoleErrors,
            failedAssets,
            brokenImages: metrics.brokenImages,
        };
    } finally {
        cdp.off('Network.responseReceived', onResp);
        cdp.off('Runtime.consoleAPICalled', onConsole);
        cdp.off('Runtime.exceptionThrown', onExc);
    }
}

async function waitForSelector(cdp, selector, timeoutMs = 6000) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
        const ok = await cdp.eval(`Boolean(document.querySelector(${JSON.stringify(selector)}))`);
        if (ok) return true;
        await new Promise((r) => setTimeout(r, 100));
    }
    throw new Error(`Timed out waiting for selector: ${selector}`);
}

async function clickListboxOption(cdp, listboxSelector, textIncludes = null, timeoutMs = 6000) {
    const deadline = Date.now() + timeoutMs;
    let box = null;
    while (Date.now() < deadline) {
        box = await cdp.eval(`(() => {
            const lb = document.querySelector(${JSON.stringify(listboxSelector)});
            if (!lb || lb.classList.contains('hidden')) return null;
            const opts = Array.from(lb.querySelectorAll('[role="option"][data-vn-option-index]'));
            if (opts.length === 0) return null;
            const needle = ${JSON.stringify(textIncludes)};
            const opt = needle
                ? opts.find(o => o.textContent.toLowerCase().includes(needle.toLowerCase()))
                : opts[0];
            if (!opt) return null;
            opt.scrollIntoView({ block: 'nearest' });
            const r = opt.getBoundingClientRect();
            if (r.width === 0 || r.height === 0) return null;
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, text: opt.textContent.trim() };
        })()`);
        if (box) break;
        await new Promise((r) => setTimeout(r, 100));
    }
    if (!box) throw new Error(`Timed out waiting for option "${textIncludes}" in ${listboxSelector}`);
    await cdp.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
    await cdp.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
    await cdp.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
    await new Promise((r) => setTimeout(r, 200));
    return box.text;
}

async function main() {
    await mkdir(OUT_DIR, { recursive: true });

    let fixtures = null;
    let chromeProc = null;
    let rootWs = null;
    let customerWs = null;
    let adminWs = null;
    const cmsSlug = `qa-p89-hero-${RAND}`;

    const matrixSummary = {
        baseUrl: BASE_URL,
        timestamp: new Date().toISOString(),
        viewports: VIEWPORTS.map((v) => v.w),
        accountRoutesCount: ACCOUNT_ROUTES.length,
        adminRoutesCount: ADMIN_ROUTES.length,
        totalChecks: 0,
        httpFailures: 0,
        redirectFailures: 0,
        overflowFailures: 0,
        h1Violations: 0,
        consoleErrorPages: 0,
        failedAssetPages: 0,
        brokenImagePages: 0,
        overallPass: false,
        results: [],
    };

    const e2eSummary = {
        baseUrl: BASE_URL,
        timestamp: new Date().toISOString(),
        assertions: {
            pdpRelatedSliderRendered: false,
            pdpRelatedSliderDistinctFromCrossRefs: false,
            pdpRelatedSliderButtonsScrollLocally: false,
            pdpZeroOverflow360And1440: false,
            vnProvinces34Returned: false,
            vnProvinceAccentInsensitiveAndWardsLoad: false,
            vnProvinceChangeResetsWard: false,
            vnAddressSavedWithoutDistrict: false,
            cmsHeroBannerPublishedAndVisibleOnHome: false,
            cmsHeroBannerDeletedAndHomeFallbackRestored: false,
            checkoutVietQrOrderCreated: false,
            hmacWebhookConfirmedOrder: false,
            adminOrderPickingList200: false,
            adminOrderFulfilledToShipped: false,
            cartToQuoteCreatedAndCartPreserved: false,
            adminQuotedAndCustomerConvertedOrder: false,
            adminCustomerCreditLimitUpdated: false,
            customerRmaSubmittedAndAdminMultiStepResolved: false,
        },
        details: {},
        overallPass: false,
        cleanup: null,
        fatalError: null,
    };

    try {
        fixtures = provisionFixtures();
        e2eSummary.details.fixtures = {
            userId: fixtures.userId,
            adminId: fixtures.adminId,
            adminRole: fixtures.adminRole,
            pdpPath: fixtures.pdpPath,
        };

        const launched = await launchChrome();
        chromeProc = launched.proc;
        const rootConn = await connectTarget(launched.wsUrl, true);
        rootWs = rootConn.ws;
        const rootCdp = rootConn.cdp;

        // Create isolated incognito BrowserContexts for Customer and Admin
        const custCtx = await rootCdp.send('Target.createBrowserContext');
        const admCtx = await rootCdp.send('Target.createBrowserContext');
        const custTarget = await rootCdp.send('Target.createTarget', {
            url: 'about:blank',
            browserContextId: custCtx.browserContextId,
        });
        const admTarget = await rootCdp.send('Target.createTarget', {
            url: 'about:blank',
            browserContextId: admCtx.browserContextId,
        });

        const custConn = await connectTarget(`ws://127.0.0.1:${launched.port}/devtools/page/${custTarget.targetId}`);
        customerWs = custConn.ws;
        const custCdp = custConn.cdp;

        const admConn = await connectTarget(`ws://127.0.0.1:${launched.port}/devtools/page/${admTarget.targetId}`);
        adminWs = admConn.ws;
        const admCdp = admConn.cdp;

        // Login Customer
        await navigate(custCdp, '/login', { w: 1280, h: 800 });
        await custCdp.realType('input[name="email"]', QA_USER_EMAIL);
        await custCdp.realType('input[name="password"]', QA_USER_PASS);
        let loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[action="/login"] button[type="submit"]');
        await loaded;

        // Login Admin
        await navigate(admCdp, '/admin/login', { w: 1280, h: 800 });
        await admCdp.realType('input[name="email"]', QA_ADMIN_EMAIL);
        await admCdp.realType('input[name="password"]', QA_ADMIN_PASS);
        loaded = waitForLoad(admCdp);
        await admCdp.realClick('form[action="/admin/login"] button[type="submit"]');
        await loaded;

        // ============================================================
        // PART A: 6-Viewport Matrix across ALL 9 Account + 13 Admin routes
        // ============================================================
        for (const route of ACCOUNT_ROUTES) {
            for (const vp of VIEWPORTS) {
                const r = await auditRoute(custCdp, route, vp);
                r.area = 'account';
                matrixSummary.results.push(r);
            }
        }
        for (const route of ADMIN_ROUTES) {
            for (const vp of VIEWPORTS) {
                const r = await auditRoute(admCdp, route, vp);
                r.area = 'admin';
                matrixSummary.results.push(r);
            }
        }

        matrixSummary.totalChecks = matrixSummary.results.length;
        for (const r of matrixSummary.results) {
            if (r.httpStatus !== 200) matrixSummary.httpFailures++;
            if (r.area === 'account' && !r.finalUrl.startsWith('/account')) matrixSummary.redirectFailures++;
            if (r.area === 'admin' && (!r.finalUrl.startsWith('/admin') || r.finalUrl === '/admin/login')) matrixSummary.redirectFailures++;
            if (r.overflowX) matrixSummary.overflowFailures++;
            if (r.h1Count !== 1) matrixSummary.h1Violations++;
            if (r.consoleErrors.length > 0) matrixSummary.consoleErrorPages++;
            if (r.failedAssets.length > 0) matrixSummary.failedAssetPages++;
            if (r.brokenImages.length > 0) matrixSummary.brokenImagePages++;
        }
        matrixSummary.overallPass =
            matrixSummary.totalChecks === (ACCOUNT_ROUTES.length + ADMIN_ROUTES.length) * VIEWPORTS.length &&
            matrixSummary.httpFailures === 0 &&
            matrixSummary.redirectFailures === 0 &&
            matrixSummary.overflowFailures === 0 &&
            matrixSummary.h1Violations === 0 &&
            matrixSummary.consoleErrorPages === 0 &&
            matrixSummary.failedAssetPages === 0 &&
            matrixSummary.brokenImagePages === 0;

        // ============================================================
        // PART B1: PDP Related Slider (P9-07)
        // ============================================================
        await navigate(custCdp, fixtures.pdpPath, { w: 1440, h: 900 });
        const pdp1440Info = await custCdp.eval(`(() => {
            const slider = document.querySelector('[data-slider]');
            const track = slider?.querySelector('[data-slider-track]');
            const cards = track ? Array.from(track.children) : [];
            const relatedMpns = cards.map(c => c.textContent).join(' ');
            const relatedLinks = Array.from(track?.querySelectorAll('a[href^="/p/"]') || []).map(a => a.getAttribute('href'));
            const xrefSection = Array.from(document.querySelectorAll('section')).find(s => s.textContent.includes('Cross-Reference'));
            const xrefLinks = xrefSection ? Array.from(xrefSection.querySelectorAll('a[href^="/p/"]')).map(a => a.getAttribute('href')) : [];
            const overlap = relatedLinks.filter(href => xrefLinks.includes(href));
            return {
                hasSlider: Boolean(slider && track),
                cardCount: cards.length,
                uniqueCardUrls: new Set(relatedLinks).size,
                xrefCount: xrefLinks.length,
                overlapWithXrefs: overlap.length,
                scrollLeftBefore: track ? track.scrollLeft : 0,
                scrollWidth: track ? track.scrollWidth : 0,
                clientWidth: track ? track.clientWidth : 0,
                docOverflow1440: document.documentElement.scrollWidth > window.innerWidth,
            };
        })()`);

        e2eSummary.assertions.pdpRelatedSliderRendered =
            pdp1440Info.hasSlider && pdp1440Info.cardCount >= 8 && pdp1440Info.cardCount <= 12;
        e2eSummary.assertions.pdpRelatedSliderDistinctFromCrossRefs =
            pdp1440Info.xrefCount >= 1 && pdp1440Info.overlapWithXrefs === 0;

        await custCdp.realClick('[data-slider-next]');
        await new Promise((r) => setTimeout(r, 450));
        const scrollAfterNext = await custCdp.eval(`document.querySelector('[data-slider-track]').scrollLeft`);
        await custCdp.realClick('[data-slider-prev]');
        await new Promise((r) => setTimeout(r, 450));
        const scrollAfterPrev = await custCdp.eval(`document.querySelector('[data-slider-track]').scrollLeft`);
        const docOverflowAfterSlide = await custCdp.eval(`document.documentElement.scrollWidth > window.innerWidth`);

        e2eSummary.assertions.pdpRelatedSliderButtonsScrollLocally =
            scrollAfterNext > pdp1440Info.scrollLeftBefore &&
            scrollAfterPrev < scrollAfterNext &&
            !docOverflowAfterSlide;

        await navigate(custCdp, fixtures.pdpPath, { w: 360, h: 800 });
        const docOverflow360 = await custCdp.eval(`document.documentElement.scrollWidth > window.innerWidth`);
        e2eSummary.assertions.pdpZeroOverflow360And1440 = !pdp1440Info.docOverflow1440 && !docOverflow360;
        e2eSummary.details.pdpSlider = { ...pdp1440Info, scrollAfterNext, scrollAfterPrev, docOverflow360 };

        // ============================================================
        // PART B2: VN 2026 2-level Address Selector (P9-10)
        // ============================================================
        const provRes = await fetch(`${BASE_URL}/api/vn-addresses/provinces`, { headers: { Accept: 'application/json' } });
        const provJson = await provRes.json();
        const provinceCount = Array.isArray(provJson.items) ? provJson.items.length : 0;
        e2eSummary.assertions.vnProvinces34Returned = provRes.status === 200 && provinceCount === 34;

        await navigate(custCdp, '/account/addresses', { w: 1280, h: 800 });
        await custCdp.realType('#account-addr-province-search', 'ho chi minh');
        await clickListboxOption(custCdp, '#account-addr-province-listbox', 'Hồ Chí Minh');
        // Wait for wards to load (ward input enabled & options populate on focus/click)
        await new Promise((r) => setTimeout(r, 400));
        await custCdp.realClick('#account-addr-ward-search');
        const firstWardText = await clickListboxOption(custCdp, '#account-addr-ward-listbox', null);
        const firstWardInfo = { text: firstWardText };
        const afterHcmSelected = await custCdp.eval(`(() => {
            const form = document.querySelector('form[action="/account/addresses"]');
            return {
                provCode: form.querySelector('[data-vn-province-code]').value,
                wardCode: form.querySelector('[data-vn-ward-code]').value,
                wardInputVal: form.querySelector('#account-addr-ward-search').value,
            };
        })()`);
        e2eSummary.assertions.vnProvinceAccentInsensitiveAndWardsLoad =
            afterHcmSelected.provCode === '79' && Boolean(firstWardInfo.text) && afterHcmSelected.wardCode !== '';

        // Verify changing province resets ward
        await custCdp.realType('#account-addr-province-search', 'ha noi');
        await clickListboxOption(custCdp, '#account-addr-province-listbox', 'Hà Nội');
        await new Promise((r) => setTimeout(r, 300));
        const afterChangeProv = await custCdp.eval(`(() => {
            const form = document.querySelector('form[action="/account/addresses"]');
            return {
                provCode: form.querySelector('[data-vn-province-code]').value,
                wardCode: form.querySelector('[data-vn-ward-code]').value,
                wardInputVal: form.querySelector('#account-addr-ward-search').value,
            };
        })()`);
        e2eSummary.assertions.vnProvinceChangeResetsWard =
            afterChangeProv.provCode === '01' && afterChangeProv.wardCode === '' && afterChangeProv.wardInputVal === '';

        // Switch back to Ho Chi Minh (79) and submit address WITHOUT district
        await custCdp.realType('#account-addr-province-search', 'ho chi minh');
        await clickListboxOption(custCdp, '#account-addr-province-listbox', 'Hồ Chí Minh');
        await new Promise((r) => setTimeout(r, 400));
        await custCdp.realClick('#account-addr-ward-search');
        await clickListboxOption(custCdp, '#account-addr-ward-listbox', null);

        await custCdp.realType('form[action="/account/addresses"] input[name="recipient_name"]', 'QA P89 Lab Recipient');
        await custCdp.realType('form[action="/account/addresses"] input[name="phone"]', '0901234567');
        await custCdp.realType('form[action="/account/addresses"] input[name="street_address"]', '140 Lê Trọng Tấn');
        const districtValBeforeSubmit = await custCdp.eval(`document.querySelector('form[action="/account/addresses"] [data-vn-district-name]').value`);
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[action="/account/addresses"] button[type="submit"]');
        await loaded;
        const addrPageText = await custCdp.eval(`document.body.innerText`);
        e2eSummary.assertions.vnAddressSavedWithoutDistrict =
            districtValBeforeSubmit === '' &&
            addrPageText.includes('QA P89 Lab Recipient') &&
            addrPageText.includes('2 cấp 2026') &&
            addrPageText.includes('79 /');
        e2eSummary.details.vnAddress = { provinceCount, firstWardInfo, afterHcmSelected, afterChangeProv, districtValBeforeSubmit };

        // ============================================================
        // PART B3: Admin CMS Carousel -> Storefront Home (P9-05)
        // ============================================================
        await navigate(admCdp, '/admin/cms', { w: 1280, h: 800 });
        const customSlideTitle = `QA Carousel Slide ${RAND}`;
        await admCdp.eval(`(() => {
            const form = document.querySelector('form[action="/admin/cms"]');
            form.querySelector('select[name="type"]').value = 'hero_banner';
            form.querySelector('select[name="status"]').value = 'published';
        })()`);
        await admCdp.realType('form[action="/admin/cms"] input[name="title"]', customSlideTitle);
        await admCdp.realType('form[action="/admin/cms"] input[name="slug"]', cmsSlug);
        await admCdp.realType('form[action="/admin/cms"] input[name="summary"]', 'Ephemeral QA carousel slide verification');
        await admCdp.realType('form[action="/admin/cms"] input[name="cta_label"]', 'Khám phá QA');
        await admCdp.realType('form[action="/admin/cms"] input[name="link_url"]', '/search');
        loaded = waitForLoad(admCdp);
        await admCdp.realClick('form[action="/admin/cms"] button[type="submit"]');
        await loaded;

        // Check storefront home /
        await navigate(custCdp, '/', { w: 1280, h: 800 });
        const homeWithCms = await custCdp.eval(`(() => {
            const carousel = document.querySelector('[data-carousel]');
            const hero = document.querySelector('h1');
            const slides = Array.from(document.querySelectorAll('[data-carousel-slide]')).map(s => s.getAttribute('data-slide-title'));
            const aboveHero = carousel && hero ? (carousel.getBoundingClientRect().bottom <= hero.getBoundingClientRect().top + 120) : false;
            return { slides, aboveHero };
        })()`);
        e2eSummary.assertions.cmsHeroBannerPublishedAndVisibleOnHome =
            homeWithCms.slides.includes(customSlideTitle) && homeWithCms.aboveHero;

        // Delete test CMS banner & verify fallback 3 curated slides
        await navigate(admCdp, '/admin/cms', { w: 1280, h: 800 });
        const deleteSelector = await admCdp.eval(`(() => {
            const rows = Array.from(document.querySelectorAll('table tbody tr'));
            const row = rows.find(r => r.textContent.includes(${JSON.stringify(cmsSlug)}));
            const delInput = row?.querySelector('form[action^="/admin/cms/"] input[name="_method"][value="DELETE"]');
            if (!delInput) return null;
            const action = delInput.closest('form').getAttribute('action');
            return 'form[action="' + action + '"]:has(input[name="_method"][value="DELETE"]) button[type="submit"]';
        })()`);
        if (!deleteSelector) throw new Error('Could not find delete button for QA CMS banner');
        loaded = waitForLoad(admCdp);
        await admCdp.realClick(deleteSelector);
        await loaded;

        await navigate(custCdp, '/', { w: 1280, h: 800 });
        const homeAfterDelete = await custCdp.eval(`Array.from(document.querySelectorAll('[data-carousel-slide]')).map(s => s.getAttribute('data-slide-title'))`);
        e2eSummary.assertions.cmsHeroBannerDeletedAndHomeFallbackRestored =
            !homeAfterDelete.includes(customSlideTitle) && homeAfterDelete.length === 3;
        e2eSummary.details.cmsCarousel = { homeWithCms, homeAfterDelete };

        // ============================================================
        // PART B4: Core Commerce & Backoffice E2E (P8-03)
        // ============================================================
        // 4.1: Add product to cart -> Checkout 3 steps (VietQR) -> Signed HMAC Webhook -> Admin Picking List -> Shipped -> Delivered
        await navigate(custCdp, fixtures.pdpPath, { w: 1280, h: 800 });
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('aside[data-pdp-buybox] form[action="/cart/items"] button[type="submit"]');
        await loaded;

        await navigate(custCdp, '/checkout?step=1', { w: 1280, h: 800 });
        // Test Checkout Step 1 2-level selector directly
        await custCdp.realType('form[data-checkout-step1] input[name="address_name"]', 'QA P89 Checkout User');
        await custCdp.realType('form[data-checkout-step1] input[name="address_phone"]', '0901234567');
        await custCdp.realType('form[data-checkout-step1] input[name="address_email"]', QA_USER_EMAIL);
        await custCdp.realType('#checkout-shipping-province-search', 'ho chi minh');
        await clickListboxOption(custCdp, '#checkout-shipping-province-listbox', 'Hồ Chí Minh');
        await new Promise((r) => setTimeout(r, 400));
        await custCdp.realClick('#checkout-shipping-ward-search');
        await clickListboxOption(custCdp, '#checkout-shipping-ward-listbox', null);
        await custCdp.realType('form[data-checkout-step1] input[name="address_line1"]', '140 Lê Trọng Tấn (Checkout Step 1)');

        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step1] button[type="submit"]');
        await loaded;

        // Step 2: select standard_national (requires tracking when shipped)
        await custCdp.realClick('form[data-checkout-step2] input[name="shipping_method"][value="standard_national"]');
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step2] button[type="submit"]');
        await loaded;

        // Step 3: VietQR
        await custCdp.realClick('form[data-checkout-step3] input[name="payment_method"][value="vietqr"]');
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step3] button[type="submit"]');
        await loaded;

        const orderConfPath = await custCdp.eval(`window.location.pathname`);
        const orderCode = orderConfPath.startsWith('/order-confirmation/') ? orderConfPath.split('/').pop() : null;
        e2eSummary.assertions.checkoutVietQrOrderCreated = Boolean(orderCode);

        // Trigger signed HMAC payment webhook
        const signed = signVietQrWebhook(orderCode);
        const webhookRes = await fetch(`${BASE_URL}/payment/callback/vietqr`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-ElecWeb-Signature': signed.signature,
            },
            body: JSON.stringify(signed.payload),
        });
        const webhookJson = await webhookRes.json();
        e2eSummary.assertions.hmacWebhookConfirmedOrder =
            webhookRes.status === 200 && webhookJson.order_status === 'confirmed';

        // Admin Picking List & Fulfill to Shipped -> Delivered
        const pickRes = await admCdp.eval(`(async () => {
            const r = await fetch('/admin/orders/${signed.orderId}/picking-list', { credentials: 'same-origin' });
            return { status: r.status, textLen: (await r.text()).length };
        })()`);
        e2eSummary.assertions.adminOrderPickingList200 = pickRes.status === 200 && pickRes.textLen > 100;

        // Transition: confirmed -> picking -> packed -> shipped -> delivered
        for (const nextStatus of ['picking', 'packed', 'shipped', 'delivered']) {
            await navigate(admCdp, `/admin/orders/${signed.orderId}`, { w: 1280, h: 800 });
            await admCdp.eval(`(() => {
                const sel = document.querySelector('form[action="/admin/orders/${signed.orderId}/transition"] select[name="status"]');
                if (!sel) throw new Error('No transition select for ${nextStatus}');
                sel.value = ${JSON.stringify(nextStatus)};
            })()`);
            if (nextStatus === 'shipped') {
                await admCdp.realType(`form[action="/admin/orders/${signed.orderId}/transition"] input[name="tracking_number"]`, `QA-TRK-${RAND}`);
            }
            loaded = waitForLoad(admCdp);
            await admCdp.realClick(`form[action="/admin/orders/${signed.orderId}/transition"] button[type="submit"]`);
            await loaded;
            const currentBadge = await admCdp.eval(`document.body.innerText`);
            if (nextStatus === 'shipped') {
                e2eSummary.assertions.adminOrderFulfilledToShipped = currentBadge.includes('shipped') || currentBadge.includes('Đang vận chuyển');
            }
        }
        e2eSummary.details.orderFlow = { orderCode, orderId: signed.orderId, webhookStatus: webhookRes.status, webhookJson, pickRes };

        // 4.2: Cart -> POST /account/quotes/from-cart (cart preserved!) -> Admin quote -> Customer convert to order
        await navigate(custCdp, fixtures.pdpPath, { w: 1280, h: 800 });
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('aside[data-pdp-buybox] form[action="/cart/items"] button[type="submit"]');
        await loaded;

        await navigate(custCdp, '/cart', { w: 1280, h: 800 });
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[action="/account/quotes/from-cart"] button[type="submit"]');
        await loaded;

        const quotesTextAfterCreate = await custCdp.eval(`document.body.innerText`);
        // Verify cart STILL preserved
        await navigate(custCdp, '/cart', { w: 1280, h: 800 });
        const cartRowsAfterRfq = await custCdp.eval(`document.querySelectorAll('table.ew-table tbody tr').length`);

        // Admin quotes pricing
        await navigate(admCdp, '/admin/quotes', { w: 1280, h: 800 });
        const rfqFormSelector = await admCdp.eval(`(() => {
            const rows = Array.from(document.querySelectorAll('table tbody tr'));
            const row = rows.find(r => r.textContent.includes(${JSON.stringify(QA_USER_EMAIL)}) || r.textContent.includes('QA P89 Customer'));
            const form = row?.querySelector('form[action^="/admin/quotes/"]');
            return form ? form.getAttribute('action') : null;
        })()`);
        if (!rfqFormSelector) throw new Error('Could not find QA customer RFQ in /admin/quotes');
        const futureDate = new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10);
        await admCdp.realType(`form[action="${rfqFormSelector}"] input[name="quoted_total"]`, '150000');
        await admCdp.eval(`(() => {
            const d = document.querySelector('form[action="${rfqFormSelector}"] input[name="valid_until"]');
            if (d) d.value = ${JSON.stringify(futureDate)};
        })()`);
        loaded = waitForLoad(admCdp);
        await admCdp.realClick(`form[action="${rfqFormSelector}"] button[type="submit"]`);
        await loaded;

        // Customer converts quote to order
        await navigate(custCdp, '/account/quotes', { w: 1280, h: 800 });
        const convertAction = await custCdp.eval(`(() => {
            const form = document.querySelector('form[action^="/account/quotes/"][action$="/convert"]');
            return form ? form.getAttribute('action') : null;
        })()`);
        if (!convertAction) throw new Error('Could not find convert button on /account/quotes');
        loaded = waitForLoad(custCdp);
        await custCdp.realClick(`form[action="${convertAction}"] button[type="submit"]`);
        await loaded;

        // Complete checkout for converted quote draft
        await custCdp.realType('form[data-checkout-step1] input[name="address_name"]', 'QA P89 Quote Convert');
        await custCdp.realType('form[data-checkout-step1] input[name="address_phone"]', '0901234567');
        await custCdp.realType('form[data-checkout-step1] input[name="address_email"]', QA_USER_EMAIL);
        await custCdp.realType('#checkout-shipping-province-search', 'ho chi minh');
        await clickListboxOption(custCdp, '#checkout-shipping-province-listbox', 'Hồ Chí Minh');
        await new Promise((r) => setTimeout(r, 400));
        await custCdp.realClick('#checkout-shipping-ward-search');
        await clickListboxOption(custCdp, '#checkout-shipping-ward-listbox', null);
        await custCdp.realType('form[data-checkout-step1] input[name="address_line1"]', '140 Lê Trọng Tấn (RFQ Convert)');
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step1] button[type="submit"]');
        await loaded;

        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step2] button[type="submit"]');
        await loaded;

        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[data-checkout-step3] button[type="submit"]');
        await loaded;

        const convertedOrderPath = await custCdp.eval(`window.location.pathname`);
        e2eSummary.assertions.cartToQuoteCreatedAndCartPreserved =
            quotesTextAfterCreate.includes('RFQ-') && cartRowsAfterRfq >= 1;
        e2eSummary.assertions.adminQuotedAndCustomerConvertedOrder =
            convertedOrderPath.startsWith('/order-confirmation/');
        e2eSummary.details.rfqFlow = { cartRowsAfterRfq, rfqFormSelector, convertAction, convertedOrderPath };

        // 4.3: Admin /admin/customers credit limit update (PATCH /admin/customers/{id}/credit)
        await navigate(admCdp, '/admin/customers', { w: 1280, h: 800 });
        await admCdp.eval(`(() => {
            const form = document.querySelector('form[action="/admin/customers/${fixtures.userId}/credit"]');
            if (!form) throw new Error('Customer credit form not found');
            const details = form.closest('details');
            if (details) details.open = true;
            form.querySelector('select[name="status"]').value = 'active';
        })()`);
        await admCdp.realType(`form[action="/admin/customers/${fixtures.userId}/credit"] input[name="credit_limit"]`, '15000000');
        await admCdp.realType(`form[action="/admin/customers/${fixtures.userId}/credit"] input[name="payment_terms_days"]`, '45');
        loaded = waitForLoad(admCdp);
        await admCdp.realClick(`form[action="/admin/customers/${fixtures.userId}/credit"] button[type="submit"]`);
        await loaded;
        const custCreditText = await admCdp.eval(`document.body.innerText`);
        e2eSummary.assertions.adminCustomerCreditLimitUpdated =
            custCreditText.includes('15.000.000') && custCreditText.includes('Đang hoạt động (PO)');

        // 4.4: Delivered order -> Customer submits RMA -> Admin multi-step transitions & resolve
        await navigate(custCdp, '/account/rma', { w: 1280, h: 800 });
        await custCdp.realType('form[action="/account/rma"] input[name="order_code"]', orderCode);
        await custCdp.eval(`(() => {
            document.querySelector('form[action="/account/rma"] select[name="reason"]').value = 'technical_defect';
        })()`);
        await custCdp.realType('form[action="/account/rma"] textarea[name="description"]', 'QA automated RMA test: MCU oscillator test defect.');
        loaded = waitForLoad(custCdp);
        await custCdp.realClick('form[action="/account/rma"] button[type="submit"]');
        await loaded;

        const rmaCreatedMatch = (await custCdp.eval(`document.body.innerText`)).match(/RMA-[A-Z0-9-]+/);
        const rmaCode = rmaCreatedMatch ? rmaCreatedMatch[0] : null;

        // Admin transitions RMA: under_review -> approved_awaiting_return -> item_received -> inspected -> resolve
        const rmaSteps = ['under_review', 'approved_awaiting_return', 'item_received', 'inspected'];
        const rmaStepLog = [];
        for (const stepVal of rmaSteps) {
            await navigate(admCdp, '/admin/rma', { w: 1280, h: 800 });
            const transitionAction = await admCdp.eval(`(() => {
                const rows = Array.from(document.querySelectorAll('table tbody tr'));
                const row = rows.find(r => r.textContent.includes(${JSON.stringify(orderCode)}));
                const form = row?.querySelector('form[action$="/transition"]');
                if (!form) return null;
                form.querySelector('select[name="status"]').value = ${JSON.stringify(stepVal)};
                return form.getAttribute('action');
            })()`);
            if (!transitionAction) throw new Error(`RMA transition form missing for step ${stepVal}`);
            loaded = waitForLoad(admCdp);
            await admCdp.realClick(`form[action="${transitionAction}"] button[type="submit"]`);
            await loaded;
            rmaStepLog.push(stepVal);
        }

        // Now resolve RMA
        await navigate(admCdp, '/admin/rma', { w: 1280, h: 800 });
        const resolveAction = await admCdp.eval(`(() => {
            const rows = Array.from(document.querySelectorAll('table tbody tr'));
            const row = rows.find(r => r.textContent.includes(${JSON.stringify(orderCode)}));
            const form = row?.querySelector('form[action$="/resolve"]');
            if (!form) return null;
            form.querySelector('select[name="resolution"]').value = 'refund';
            return form.getAttribute('action');
        })()`);
        if (!resolveAction) throw new Error('RMA resolve form missing after inspected');
        loaded = waitForLoad(admCdp);
        await admCdp.realClick(`form[action="${resolveAction}"] button[type="submit"]`);
        await loaded;

        const rmaFinalText = await admCdp.eval(`document.body.innerText`);
        e2eSummary.assertions.customerRmaSubmittedAndAdminMultiStepResolved =
            Boolean(rmaCode) &&
            rmaStepLog.length === 4 &&
            rmaFinalText.includes('Đã xử lý kết quả RMA');
        e2eSummary.details.rmaFlow = { rmaCode, rmaStepLog, resolveAction };
    } catch (err) {
        e2eSummary.fatalError = String(err?.stack || err?.message || err);
    } finally {
        for (const ws of [customerWs, adminWs, rootWs]) {
            if (ws) {
                try { ws.close(); } catch { /* ignore */ }
            }
        }
        if (chromeProc) {
            try { chromeProc.kill('SIGKILL'); } catch { /* ignore */ }
        }
        if (fixtures) {
            try {
                e2eSummary.cleanup = cleanupRunData({
                    userId: fixtures.userId,
                    adminId: fixtures.adminId,
                    cmsSlug,
                    invSnapshot: fixtures.invSnapshot,
                });
            } catch (cleanupErr) {
                e2eSummary.cleanup = { error: String(cleanupErr?.message || cleanupErr) };
            }
        }
        e2eSummary.overallPass =
            e2eSummary.fatalError === null &&
            Object.values(e2eSummary.assertions).every(Boolean);

        await writeFile(
            path.join(OUT_DIR, 'account-admin-6viewport-results.json'),
            JSON.stringify(matrixSummary, null, 2)
        );
        await writeFile(
            path.join(OUT_DIR, 'phase8-9-e2e-results.json'),
            JSON.stringify(e2eSummary, null, 2)
        );
    }

    console.log(JSON.stringify({
        matrix: {
            totalChecks: matrixSummary.totalChecks,
            httpFailures: matrixSummary.httpFailures,
            redirectFailures: matrixSummary.redirectFailures,
            overflowFailures: matrixSummary.overflowFailures,
            h1Violations: matrixSummary.h1Violations,
            consoleErrorPages: matrixSummary.consoleErrorPages,
            failedAssetPages: matrixSummary.failedAssetPages,
            brokenImagePages: matrixSummary.brokenImagePages,
            overallPass: matrixSummary.overallPass,
        },
        e2e: {
            overallPass: e2eSummary.overallPass,
            fatalError: e2eSummary.fatalError,
            assertions: e2eSummary.assertions,
            cleanup: e2eSummary.cleanup,
        },
    }, null, 2));

    if (!matrixSummary.overallPass || !e2eSummary.overallPass) {
        process.exitCode = 1;
    }
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
