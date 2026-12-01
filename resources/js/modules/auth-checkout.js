/**
 * Auth & Checkout Lightweight Interactions:
 * - Register account_type section toggle & 4-level password strength meter
 * - Checkout Step 1 saved address autofill, Step 2 VAT fields & profile fill, Step 3 PO toggle
 * - Order confirmation payment countdown & status polling (with AbortController cleanup)
 */
export function initAuthCheckout(root = document) {
    const ac = new AbortController();
    const timers = [];

    // 1. Register account_type toggle
    const regForm = root.querySelector('[data-register-form]');
    if (regForm) {
        const syncAccountType = (type) => {
            regForm.querySelectorAll('[data-account-section]').forEach((sec) => {
                sec.classList.toggle('hidden', sec.dataset.accountSection !== type);
            });
            regForm.querySelectorAll('[data-account-type-card]').forEach((card) => {
                const active = card.dataset.accountTypeCard === type;
                card.classList.toggle('border-[#004A85]', active);
                card.classList.toggle('bg-[#EBF3FA]', active);
                card.classList.toggle('border-[#D0D7DE]', !active);
                card.classList.toggle('bg-white', !active);
            });
        };

        regForm.addEventListener(
            'change',
            (event) => {
                const radio = event.target.closest?.('[data-account-type-radio]');
                if (radio) syncAccountType(radio.value);
            },
            { signal: ac.signal }
        );

        // Password strength 4 levels
        const pwInput = regForm.querySelector('[data-password-strength-input]');
        const meter = regForm.querySelector('[data-password-strength-meter]');
        if (pwInput && meter) {
            const labelEl = meter.querySelector('[data-pw-label]');
            const bars = Array.from(meter.querySelectorAll('[data-pw-bar]'));
            const levels = [
                { text: 'Chưa nhập', color: 'bg-[#D0D7DE]' },
                { text: 'Yếu', color: 'bg-[#B91C1C]' },
                { text: 'Trung bình', color: 'bg-[#B45309]' },
                { text: 'Khá', color: 'bg-[#0070C0]' },
                { text: 'Mạnh', color: 'bg-[#157347]' },
            ];

            pwInput.addEventListener(
                'input',
                () => {
                    const v = pwInput.value || '';
                    let score = 0;
                    if (v.length >= 8) score += 1;
                    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score += 1;
                    if (/\d/.test(v)) score += 1;
                    if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) score += 1;
                    if (v.length === 0) score = 0;

                    const cfg = levels[score] || levels[0];
                    bars.forEach((bar, i) => {
                        bar.className = `h-1.5 rounded-full ${i < score ? cfg.color : 'bg-[#D0D7DE]'}`;
                    });
                    if (labelEl) {
                        labelEl.textContent = `Độ mạnh mật khẩu: ${cfg.text}`;
                    }
                },
                { signal: ac.signal }
            );
        }
    }

    // 2. Checkout Step 1: Saved address radio autofill
    const step1 = root.querySelector('[data-checkout-step1]');
    if (step1) {
        step1.addEventListener(
            'change',
            (event) => {
                const radio = event.target.closest?.('[data-saved-address]');
                if (!radio) return;
                const setVal = (name, val) => {
                    const el = step1.querySelector(`[name="${name}"]`);
                    if (el && val !== undefined) el.value = val;
                };
                setVal('address_name', radio.dataset.addrName || '');
                setVal('address_phone', radio.dataset.addrPhone || '');
                setVal('address_email', radio.dataset.addrEmail || '');
                setVal('address_line1', radio.dataset.addrLine1 || '');
                setVal('ward', radio.dataset.addrWard || '');
                setVal('district', radio.dataset.addrDistrict || '');
                setVal('province', radio.dataset.addrProvince || '');
            },
            { signal: ac.signal }
        );
    }

    // 3. Checkout Step 2: VAT fields toggle & VAT profile autofill
    const step2 = root.querySelector('[data-checkout-step2]');
    if (step2) {
        const vatToggle = step2.querySelector('[data-vat-fields-toggle]');
        const vatPanel = step2.querySelector('[data-vat-fields-panel]');
        if (vatToggle && vatPanel) {
            vatToggle.addEventListener(
                'change',
                () => {
                    vatPanel.classList.toggle('hidden', !vatToggle.checked);
                },
                { signal: ac.signal }
            );
        }

        step2.addEventListener(
            'click',
            (event) => {
                const btn = event.target.closest?.('[data-vat-profile-fill]');
                if (!btn) return;
                const setVal = (name, val) => {
                    const el = step2.querySelector(`[name="${name}"]`);
                    if (el && val !== undefined) el.value = val;
                };
                setVal('vat_company_name', btn.dataset.vpCompany || '');
                setVal('vat_tax_code', btn.dataset.vpTax || '');
                setVal('vat_address', btn.dataset.vpAddress || '');
                setVal('vat_email', btn.dataset.vpEmail || '');
            },
            { signal: ac.signal }
        );
    }

    // 4. Checkout Step 3: PO fields toggle
    const step3 = root.querySelector('[data-checkout-step3]');
    if (step3) {
        const poPanel = step3.querySelector('[data-po-fields-panel]');
        if (poPanel) {
            step3.addEventListener(
                'change',
                (event) => {
                    const radio = event.target.closest?.('[data-payment-method-radio]');
                    if (!radio) return;
                    poPanel.classList.toggle('hidden', radio.value !== 'po');
                },
                { signal: ac.signal }
            );
        }
    }

    // 5. Order Confirmation: VietQR countdown & server status polling
    const pollRoot = root.querySelector('[data-order-poll-url]');
    if (pollRoot) {
        const pollUrl = pollRoot.dataset.orderPollUrl;
        const expiresAtStr = pollRoot.dataset.paymentExpiresAt;
        const countdownEl = pollRoot.querySelector('[data-payment-countdown]');
        const pollStatusEl = pollRoot.querySelector('[data-poll-status]');

        if (countdownEl && expiresAtStr) {
            const targetMs = Date.parse(expiresAtStr);
            if (!Number.isNaN(targetMs)) {
                const updateClock = () => {
                    const remSec = Math.max(0, Math.floor((targetMs - Date.now()) / 1000));
                    const mins = String(Math.floor(remSec / 60)).padStart(2, '0');
                    const secs = String(remSec % 60).padStart(2, '0');
                    countdownEl.textContent = `${mins}:${secs}`;
                };
                updateClock();
                timers.push(window.setInterval(updateClock, 1000));
            }
        }

        if (pollUrl) {
            const pollOnce = async () => {
                try {
                    const res = await fetch(pollUrl, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: ac.signal,
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    const st = String(data.order_status || data.status || '');
                    const paySt = String(data.payment_status || '');

                    if (
                        ['succeeded', 'paid'].includes(paySt) ||
                        ['confirmed', 'picking', 'packed', 'shipped', 'delivered', 'completed', 'expired', 'cancelled'].includes(st)
                    ) {
                        if (pollStatusEl) {
                            pollStatusEl.textContent = 'Trạng thái đơn hàng đã thay đổi — đang tải lại trang...';
                        }
                        window.location.reload();
                    }
                } catch {
                    // Ignore transient network errors or AbortError
                }
            };

            timers.push(window.setInterval(pollOnce, 5000));
        }
    }

    return () => {
        ac.abort();
        timers.forEach((id) => clearInterval(id));
    };
}
