/**
 * Lazy Firebase Modular JS Client for Google OAuth2 (P9-11 / P9-12)
 * - Fetches public config from GET /auth/firebase/config (never reads private secrets or VITE_* secrets)
 * - Dynamically imports firebase/app & firebase/auth ONLY when enabled and invoked (or completing a pending redirect)
 * - Uses inMemoryPersistence, popup on desktop with mobile/blocked-popup redirect fallback
 * - Exchanges ID token with Laravel CSRF-protected endpoints, then immediately calls signOut(auth)
 * - Laravel session is authoritative; NEVER stores ID tokens in localStorage or sessionStorage
 */
const REDIRECT_PENDING_KEY = 'ew_firebase_redirect_pending';

let firebaseAuthInstance = null;

async function loadFirebaseAuth(webConfig) {
    if (firebaseAuthInstance) return firebaseAuthInstance;
    const [{ initializeApp, getApps }, authMod] = await Promise.all([
        import('firebase/app'),
        import('firebase/auth'),
    ]);
    const app = getApps().length > 0 ? getApps()[0] : initializeApp(webConfig);
    const auth = authMod.getAuth(app);
    await authMod.setPersistence(auth, authMod.inMemoryPersistence);
    firebaseAuthInstance = { auth, authMod };
    return firebaseAuthInstance;
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function isMobileBrowser() {
    return /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
}

function isSafeInternalRedirect(url) {
    return typeof url === 'string' && url.startsWith('/') && !url.startsWith('//');
}

function setRedirectPending(pending) {
    try {
        if (pending) {
            window.sessionStorage?.setItem(REDIRECT_PENDING_KEY, '1');
        } else {
            window.sessionStorage?.removeItem(REDIRECT_PENDING_KEY);
        }
    } catch {
        // Ignore storage restrictions in hardened browsers
    }
}

function hasRedirectPending() {
    try {
        return window.sessionStorage?.getItem(REDIRECT_PENDING_KEY) === '1';
    } catch {
        return false;
    }
}

function isPopupCancelError(err) {
    const code = err?.code || '';
    return code === 'auth/popup-closed-by-user' || code === 'auth/cancelled-popup-request';
}

function formatFirebaseError(err) {
    const code = err?.code || '';
    if (isPopupCancelError(err)) {
        return 'Bạn đã hủy cửa sổ đăng nhập Google.';
    }
    if (code === 'auth/popup-blocked') {
        return 'Trình duyệt đã chặn cửa sổ popup Google. Vui lòng cho phép popup và thử lại.';
    }
    if (code === 'auth/network-request-failed') {
        return 'Không thể kết nối máy chủ xác thực Google. Vui lòng thử lại.';
    }
    return err?.message || 'Đăng nhập Google không thành công. Vui lòng thử lại.';
}

export function initFirebaseAuth(root = document) {
    const ac = new AbortController();

    // Coordinated logout: if Laravel flagged firebase_sign_out after POST /logout or POST /admin/logout,
    // clear any pending redirect marker and sign out any in-memory Firebase auth instance.
    if (document.body?.dataset?.firebaseSignOut === 'true') {
        setRedirectPending(false);
        if (firebaseAuthInstance) {
            firebaseAuthInstance.authMod.signOut(firebaseAuthInstance.auth).catch(() => {});
        }
    }

    const loginBtn = root.querySelector('[data-firebase-google-login]');
    const linkBtn = root.querySelector('[data-firebase-google-link]');
    const unlinkForm = root.querySelector('[data-firebase-google-unlink-form]');
    const statusEl = root.querySelector('[data-firebase-status]');
    const reasonEl = root.querySelector('[data-firebase-reason]');

    if (!loginBtn && !linkBtn && !unlinkForm) {
        return () => ac.abort();
    }

    const showStatus = (msg, tone = 'info') => {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.classList.remove(
            'hidden',
            'border-[#157347]/40', 'bg-[#E8F5E9]', 'text-[#157347]',
            'border-[#B91C1C]/40', 'bg-[#FEE2E2]', 'text-[#B91C1C]',
            'border-[#B45309]/40', 'bg-[#FEF3C7]', 'text-[#92400E]'
        );
        if (tone === 'ok') {
            statusEl.classList.add('border-[#157347]/40', 'bg-[#E8F5E9]', 'text-[#157347]');
        } else if (tone === 'warn') {
            statusEl.classList.add('border-[#B45309]/40', 'bg-[#FEF3C7]', 'text-[#92400E]');
        } else {
            statusEl.classList.add('border-[#B91C1C]/40', 'bg-[#FEE2E2]', 'text-[#B91C1C]');
        }
    };

    let publicConfig = null;

    const disableButtons = (reason) => {
        const text = reason || 'Đăng nhập Google (Firebase) chưa được cấu hình trên môi trường này.';
        if (loginBtn) {
            loginBtn.disabled = true;
            loginBtn.title = text;
        }
        if (linkBtn) {
            linkBtn.disabled = true;
            linkBtn.title = text;
        }
        if (reasonEl) {
            reasonEl.textContent = text;
            reasonEl.classList.remove('hidden');
        }
    };

    const exchangeLoginToken = async (idToken) => {
        const redirectInput = root.querySelector('input[name="redirect"]');
        const rememberInput = root.querySelector('input[name="remember"]');
        const res = await fetch('/auth/firebase/google', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                id_token: idToken,
                remember: Boolean(rememberInput?.checked),
                redirect: redirectInput?.value || '/account',
            }),
        });

        const payload = await res.json().catch(() => ({}));
        if (res.ok && (payload.status === 'authenticated' || payload.status === 'two_factor_required')) {
            const target = isSafeInternalRedirect(payload.redirect) ? payload.redirect : '/account';
            window.location.assign(target);
            return;
        }
        showStatus(payload.message || `Đăng nhập Google thất bại (HTTP ${res.status}).`, res.status === 503 ? 'warn' : 'error');
    };

    const exchangeLinkToken = async (idToken, currentPassword) => {
        const res = await fetch('/account/security/oauth/google/link', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                current_password: currentPassword,
                id_token: idToken,
            }),
        });
        const payload = await res.json().catch(() => ({}));
        if (res.ok && payload.status === 'linked') {
            showStatus(`Đã liên kết tài khoản Google (${payload.email || 'Google'}) thành công.`, 'ok');
            window.setTimeout(() => window.location.reload(), 600);
            return;
        }
        showStatus(payload.message || `Liên kết Google thất bại (HTTP ${res.status}).`, res.status === 503 ? 'warn' : 'error');
    };

    const startRedirectLogin = async (auth, authMod, provider) => {
        setRedirectPending(true);
        await authMod.signInWithRedirect(auth, provider);
    };

    const obtainIdTokenAndRun = async (mode) => {
        if (!publicConfig?.enabled || !publicConfig?.web_config) {
            disableButtons(publicConfig?.reason);
            return;
        }

        let currentPassword = '';
        if (mode === 'link') {
            const pwdInput = root.querySelector('[data-firebase-link-password]');
            currentPassword = (pwdInput?.value || '').trim();
            if (!currentPassword) {
                showStatus('Vui lòng nhập mật khẩu hiện tại trước khi liên kết tài khoản Google.', 'warn');
                pwdInput?.focus();
                return;
            }
        }

        const btn = mode === 'link' ? linkBtn : loginBtn;
        if (btn) btn.disabled = true;

        let loaded = null;
        try {
            loaded = await loadFirebaseAuth(publicConfig.web_config);
            const { auth, authMod } = loaded;
            const provider = new authMod.GoogleAuthProvider();
            provider.setCustomParameters({ prompt: 'select_account' });

            let cred = null;
            if (mode === 'login' && isMobileBrowser()) {
                await startRedirectLogin(auth, authMod, provider);
                return;
            }
            try {
                cred = await authMod.signInWithPopup(auth, provider);
            } catch (popupErr) {
                if (mode === 'login' && popupErr?.code === 'auth/popup-blocked') {
                    showStatus('Trình duyệt đã chặn popup Google. Đang chuyển hướng xác thực...', 'warn');
                    await startRedirectLogin(auth, authMod, provider);
                    return;
                }
                throw popupErr;
            }

            const idToken = await cred.user.getIdToken();
            if (mode === 'link') {
                await exchangeLinkToken(idToken, currentPassword);
            } else {
                await exchangeLoginToken(idToken);
            }
        } catch (err) {
            setRedirectPending(false);
            showStatus(formatFirebaseError(err), isPopupCancelError(err) ? 'warn' : 'error');
        } finally {
            // Immediately sign out client Firebase SDK; Laravel session is authoritative
            if (loaded) {
                await loaded.authMod.signOut(loaded.auth).catch(() => {});
            }
            if (btn) btn.disabled = false;
        }
    };

    // Fetch public config (non-blocking)
    fetch('/auth/firebase/config', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((res) => (res.ok ? res.json() : { enabled: false }))
        .then(async (cfg) => {
            publicConfig = cfg;
            if (!cfg?.enabled || !cfg?.web_config) {
                setRedirectPending(false);
                disableButtons(cfg?.reason);
                return;
            }
            if (loginBtn) {
                loginBtn.disabled = false;
                const lbl = loginBtn.querySelector('[data-firebase-btn-label]');
                if (lbl) lbl.textContent = 'Đăng nhập bằng Google';
            }
            if (linkBtn) {
                linkBtn.disabled = false;
            }
            if (reasonEl) reasonEl.classList.add('hidden');

            // Complete pending redirect login (mobile or desktop popup-blocked fallback)
            if (loginBtn && hasRedirectPending()) {
                setRedirectPending(false);
                let loaded = null;
                try {
                    loaded = await loadFirebaseAuth(cfg.web_config);
                    const result = await loaded.authMod.getRedirectResult(loaded.auth);
                    if (result?.user) {
                        const idToken = await result.user.getIdToken();
                        await loaded.authMod.signOut(loaded.auth).catch(() => {});
                        await exchangeLoginToken(idToken);
                    }
                } catch (err) {
                    showStatus(formatFirebaseError(err), isPopupCancelError(err) ? 'warn' : 'error');
                } finally {
                    if (loaded) {
                        await loaded.authMod.signOut(loaded.auth).catch(() => {});
                    }
                }
            }
        })
        .catch(() => {
            disableButtons('Không thể kiểm tra cấu hình đăng nhập Google lúc này.');
        });

    loginBtn?.addEventListener('click', () => obtainIdTokenAndRun('login'), { signal: ac.signal });
    linkBtn?.addEventListener('click', () => obtainIdTokenAndRun('link'), { signal: ac.signal });

    unlinkForm?.addEventListener(
        'submit',
        async (event) => {
            event.preventDefault();
            const pwdInput = unlinkForm.querySelector('input[name="current_password"]');
            const currentPassword = (pwdInput?.value || '').trim();
            if (!currentPassword) {
                showStatus('Vui lòng nhập mật khẩu hiện tại để hủy liên kết Google.', 'warn');
                pwdInput?.focus();
                return;
            }
            try {
                const res = await fetch('/account/security/oauth/google/link', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ current_password: currentPassword }),
                });
                const payload = await res.json().catch(() => ({}));
                if (res.ok && payload.status === 'unlinked') {
                    showStatus('Đã hủy liên kết tài khoản Google thành công.', 'ok');
                    window.setTimeout(() => window.location.reload(), 600);
                } else {
                    showStatus(payload.message || `Hủy liên kết thất bại (HTTP ${res.status}).`, 'error');
                }
            } catch {
                showStatus('Lỗi kết nối khi hủy liên kết Google.', 'error');
            }
        },
        { signal: ac.signal }
    );

    return () => ac.abort();
}
