#!/usr/bin/env node
/**
 * Focused Real-Browser CDP E2E QA for Customer & Admin POST Logout
 * - Strictly ephemeral own-run qa-*@example.invalid fixtures (CSPRNG passwords in memory only)
 * - NEVER touches existing users or demo accounts (IDs 10/11)
 * - Cleanup in try/finally disables ONLY exact own-run (id, email) records
 */
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const BASE_URL = process.argv[2] || 'http://elecweb-huit.test';
const OUT_DIR = path.resolve('docs/verification/browser');
const CHROME_BIN = process.env.CHROME_BIN || '/usr/bin/google-chrome';

function runLerdPhpJson(phpCode, stdinPayload) {
    const out = execFileSync('lerd', ['php', '-r', phpCode], {
        input: JSON.stringify(stdinPayload),
        encoding: 'utf8',
        stdio: ['pipe', 'pipe', 'pipe'],
    });
    const lines = out.trim().split('\n');
    return JSON.parse(lines[lines.length - 1]);
}

function provisionFixtures(customerEmail, customerPass, adminEmail, adminPass) {
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $in = json_decode(file_get_contents('php://stdin'), true);

        $cust = App\\Models\\User::create([
            'name' => 'QA Logout Customer',
            'email' => $in['customerEmail'],
            'password' => Illuminate\\Support\\Facades\\Hash::make($in['customerPass']),
            'account_type' => 'individual',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $admin = App\\Models\\User::create([
            'name' => 'QA Logout Admin',
            'email' => $in['adminEmail'],
            'password' => Illuminate\\Support\\Facades\\Hash::make($in['adminPass']),
            'account_type' => 'individual',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $role = App\\Models\\Role::where('name', 'super_admin')->first();
        if ($role) {
            $admin->roles()->syncWithoutDetaching([$role->id]);
        }

        echo json_encode([
            'customer' => ['id' => $cust->id, 'email' => $cust->email],
            'admin' => ['id' => $admin->id, 'email' => $admin->email],
        ]) . "\\n";
    `;
    return runLerdPhpJson(php, { customerEmail, customerPass, adminEmail, adminPass });
}

function disableOwnFixtures(targets) {
    if (!targets.length) return { disabled_ids: [] };
    const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        $targets = json_decode(file_get_contents('php://stdin'), true);
        $disabled = [];
        foreach ($targets as $t) {
            $u = App\\Models\\User::where('id', $t['id'])->where('email', $t['email'])->first();
            if ($u) {
                $u->is_active = false;
                $u->save();
                $u->roles()->detach();
                Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $u->id)->delete();
                $disabled[] = $u->id;
            }
        }
        echo json_encode(['disabled_ids' => $disabled]) . "\\n";
    `;
    return runLerdPhpJson(php, targets);
}

async function launchChrome() {
    const port = 9300 + Math.floor(Math.random() * 400);
    const proc = spawn(
        CHROME_BIN,
        [
            '--headless=new',
            '--no-sandbox',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            `--remote-debugging-port=${port}`,
            '--window-size=1440,900',
            'about:blank',
        ],
        { stdio: 'ignore' }
    );
    const endpoint = `http://127.0.0.1:${port}/json/list`;
    for (let i = 0; i < 40; i++) {
        try {
            const res = await fetch(endpoint);
            if (res.ok) {
                const targets = await res.json();
                const page = targets.find((t) => t.type === 'page');
                if (page?.webSocketDebuggerUrl) return { proc, wsUrl: page.webSocketDebuggerUrl };
            }
        } catch {}
        await new Promise((r) => setTimeout(r, 150));
    }
    proc.kill('SIGKILL');
    throw new Error('Chrome failed to start');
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
        if (res.exceptionDetails) throw new Error(res.exceptionDetails.exception?.description || res.exceptionDetails.text);
        return res.result?.value;
    }
    async realClick(selector) {
        const box = await this.eval(`(() => {
            const el = document.querySelector(${JSON.stringify(selector)});
            if (!el) return null;
            el.scrollIntoView({ block: 'center', inline: 'center' });
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
        })()`);
        if (!box || box.w === 0 || box.h === 0) throw new Error(`Not visible for realClick: ${selector}`);
        await this.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
        await this.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
        await this.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
    }
    async realType(selector, text) {
        await this.realClick(selector);
        await this.send('Input.insertText', { text });
    }
}

function waitForLoad(cdp, timeoutMs = 12000) {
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

async function main() {
    await mkdir(OUT_DIR, { recursive: true });
    const rand = randomBytes(4).toString('hex');
    const customerEmail = `qa-logout-user-${rand}@example.invalid`;
    const customerPass = `Qa!${randomBytes(10).toString('base64url')}9`;
    const adminEmail = `qa-logout-admin-${rand}@example.invalid`;
    const adminPass = `Qa!${randomBytes(10).toString('base64url')}9`;

    const cleanupTargets = [];
    let proc = null;
    let ws = null;
    const report = {
        baseUrl: BASE_URL,
        timestamp: new Date().toISOString(),
        customer: {},
        admin: {},
        cleanup: null,
        overallPass: false,
        fatalError: null,
    };

    try {
        const fixtures = provisionFixtures(customerEmail, customerPass, adminEmail, adminPass);
        cleanupTargets.push(fixtures.customer, fixtures.admin);

        const launched = await launchChrome();
        proc = launched.proc;
        ws = new WebSocket(launched.wsUrl);
        await new Promise((resolve, reject) => {
            ws.addEventListener('open', resolve, { once: true });
            ws.addEventListener('error', reject, { once: true });
        });

        const cdp = new CDPClient(ws);
        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');
        await cdp.send('Network.enable');
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });

        // 1. Customer login -> verify header & sidebar logout buttons >= 44px -> real click logout -> /account redirects to /login
        let loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/login` });
        await loaded;
        await cdp.realType('input[name="email"]', customerEmail);
        await cdp.realType('input[name="password"]', customerPass);
        loaded = waitForLoad(cdp);
        await cdp.realClick('button[type="submit"]');
        await loaded;

        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/account` });
        await loaded;

        await cdp.realClick('[data-account-dropdown] > summary');
        await new Promise((r) => setTimeout(r, 120));

        const custBtns = await cdp.eval(`(() => {
            const h = document.querySelector('[data-logout-button="header"]');
            const s = document.querySelector('[data-logout-button="account-sidebar"]');
            return {
                path: window.location.pathname,
                headerBtnHeight: h ? Math.round(h.getBoundingClientRect().height) : 0,
                sidebarBtnHeight: s ? Math.round(s.getBoundingClientRect().height) : 0,
                headerFormMethod: h?.closest('form')?.getAttribute('method')?.toUpperCase() || null,
                headerFormAction: h?.closest('form')?.getAttribute('action') || null,
            };
        })()`);

        loaded = waitForLoad(cdp);
        await cdp.realClick('[data-logout-button="header"]');
        await loaded;
        const afterCustLogoutPath = await cdp.eval(`window.location.pathname`);

        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/account` });
        await loaded;
        const protectedCustPath = await cdp.eval(`window.location.pathname`);

        report.customer = {
            ...custBtns,
            afterLogoutPath: afterCustLogoutPath,
            protectedRedirectPath: protectedCustPath,
            pass: Boolean(
                custBtns.path === '/account' &&
                custBtns.headerBtnHeight >= 44 &&
                custBtns.sidebarBtnHeight >= 44 &&
                custBtns.headerFormMethod === 'POST' &&
                custBtns.headerFormAction === '/logout' &&
                protectedCustPath === '/login'
            ),
        };

        // 2. Admin login -> verify header & sidebar logout buttons >= 44px -> real click logout -> /admin redirects to /admin/login
        await cdp.send('Network.clearBrowserCookies');
        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/admin/login` });
        await loaded;
        await cdp.realType('input[name="email"]', adminEmail);
        await cdp.realType('input[name="password"]', adminPass);
        loaded = waitForLoad(cdp);
        await cdp.realClick('button[type="submit"]');
        await loaded;

        const adminBtns = await cdp.eval(`(() => {
            const h = document.querySelector('[data-logout-button="admin-header"]');
            const s = document.querySelector('[data-logout-button="admin-sidebar"]');
            return {
                path: window.location.pathname,
                headerBtnHeight: h ? Math.round(h.getBoundingClientRect().height) : 0,
                sidebarBtnHeight: s ? Math.round(s.getBoundingClientRect().height) : 0,
                headerFormMethod: h?.closest('form')?.getAttribute('method')?.toUpperCase() || null,
                headerFormAction: h?.closest('form')?.getAttribute('action') || null,
            };
        })()`);

        loaded = waitForLoad(cdp);
        await cdp.realClick('[data-logout-button="admin-header"]');
        await loaded;
        const afterAdminLogoutPath = await cdp.eval(`window.location.pathname`);

        loaded = waitForLoad(cdp);
        await cdp.send('Page.navigate', { url: `${BASE_URL}/admin` });
        await loaded;
        const protectedAdminPath = await cdp.eval(`window.location.pathname`);

        report.admin = {
            ...adminBtns,
            afterLogoutPath: afterAdminLogoutPath,
            protectedRedirectPath: protectedAdminPath,
            pass: Boolean(
                adminBtns.path.startsWith('/admin') &&
                adminBtns.path !== '/admin/login' &&
                adminBtns.headerBtnHeight >= 44 &&
                adminBtns.sidebarBtnHeight >= 44 &&
                adminBtns.headerFormMethod === 'POST' &&
                adminBtns.headerFormAction === '/admin/logout' &&
                protectedAdminPath === '/admin/login'
            ),
        };

        report.overallPass = Boolean(report.customer.pass && report.admin.pass);
    } catch (err) {
        report.fatalError = String(err?.message || err);
        report.overallPass = false;
    } finally {
        if (ws) try { ws.close(); } catch {}
        if (proc) try { proc.kill('SIGKILL'); } catch {}
        try {
            report.cleanup = disableOwnFixtures(cleanupTargets);
        } catch (cleanupErr) {
            report.cleanup = { error: String(cleanupErr?.message || cleanupErr) };
        }
        await writeFile(path.join(OUT_DIR, 'logout-e2e-results.json'), JSON.stringify(report, null, 2));
        console.log(JSON.stringify(report, null, 2));
    }
    if (!report.overallPass) process.exit(1);
}

main();
