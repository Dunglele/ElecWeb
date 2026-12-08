/**
 * Vietnam 2026 2-level Administrative Address Selector (Tỉnh/TP -> Xã/Phường/Đặc khu).
 *
 * Features:
 * - Local internal API `/api/vn-addresses/provinces` & `/api/vn-addresses/wards` (zero external runtime calls)
 * - Vietnamese diacritic-insensitive search (including đ/Đ)
 * - Accessible keyboard navigation (ArrowDown / ArrowUp / Enter / Escape / Home / End)
 * - Touch targets >= 44x44px, explicit loading & error/retry states
 * - Resets ward automatically when province changes
 * - Preserves legacy 3-level saved addresses untouched when selected in Checkout
 */

const provinceCache = new Map(); // apiUrl -> Array<Province>
const wardCache = new Map(); // `${apiUrl}|${provinceCode}` -> Array<Ward>

export function normalizeVietnamese(text) {
    return String(text || '')
        .trim()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .toLowerCase()
        .replace(/[^a-z0-9\s]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function unitTypeBadge(unitType) {
    if (!unitType) return '';
    if (unitType === 'Đặc khu') {
        return '<span class="ml-2 shrink-0 rounded-[3px] bg-[#EBF3FA] px-1.5 py-0.5 text-[11px] font-semibold text-[#004A85]">Đặc khu</span>';
    }
    return `<span class="ml-2 shrink-0 text-[11px] text-[#4A5568]">${escapeHtml(unitType)}</span>`;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

async function fetchProvinces(apiUrl, signal) {
    if (provinceCache.has(apiUrl)) {
        return provinceCache.get(apiUrl);
    }

    const res = await fetch(apiUrl, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        signal,
    });
    if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    const items = Array.isArray(data.items)
        ? data.items.map((item) => ({
              ...item,
              _search: normalizeVietnamese(`${item.name || ''} ${item.code || ''}`),
          }))
        : [];
    provinceCache.set(apiUrl, items);
    return items;
}

async function fetchWards(apiUrl, provinceCode, signal) {
    const key = `${apiUrl}|${provinceCode}`;
    if (wardCache.has(key)) {
        return wardCache.get(key);
    }

    const url = `${apiUrl}?province_code=${encodeURIComponent(provinceCode)}`;
    const res = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        signal,
    });
    if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    const items = Array.isArray(data.items)
        ? data.items.map((item) => ({
              ...item,
              _search: normalizeVietnamese(`${item.name || ''} ${item.code || ''}`),
          }))
        : [];
    wardCache.set(key, items);
    return items;
}

function attachCombobox({
    input,
    listbox,
    statusEl,
    clearBtn,
    getItems,
    onSelect,
    onClear,
    signal,
    emptyText,
}) {
    let allItems = [];
    let filteredItems = [];
    let activeIndex = -1;
    let isOpen = false;
    let isLoading = false;
    let hasError = false;

    const setStatus = (msg, isError = false, retryFn = null) => {
        if (!statusEl) return;
        if (!msg) {
            statusEl.classList.add('hidden');
            statusEl.innerHTML = '';
            return;
        }
        statusEl.classList.remove('hidden');
        statusEl.className = isError
            ? 'text-[12px] text-[#B91C1C] flex items-center gap-2'
            : 'text-[12px] text-[#4A5568]';
        if (isError && retryFn) {
            statusEl.innerHTML = `<span>${escapeHtml(msg)}</span><button type="button" data-vn-retry class="underline font-semibold cursor-pointer">Thử lại</button>`;
            const btn = statusEl.querySelector('[data-vn-retry]');
            if (btn) {
                btn.addEventListener('click', () => retryFn(), { once: true, signal });
            }
        } else {
            statusEl.textContent = msg;
        }
    };

    const close = () => {
        isOpen = false;
        activeIndex = -1;
        listbox.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    };

    const highlight = (idx) => {
        const opts = Array.from(listbox.querySelectorAll('[role="option"]'));
        if (opts.length === 0) {
            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');
            return;
        }
        const bounded = Math.max(0, Math.min(idx, opts.length - 1));
        activeIndex = bounded;
        opts.forEach((opt, i) => {
            const active = i === bounded;
            opt.setAttribute('aria-selected', active ? 'true' : 'false');
            opt.classList.toggle('bg-[#EBF3FA]', active);
            opt.classList.toggle('text-[#003366]', active);
            if (active) {
                input.setAttribute('aria-activedescendant', opt.id);
                opt.scrollIntoView({ block: 'nearest' });
            }
        });
    };

    const renderOptions = (query = '') => {
        const needle = normalizeVietnamese(query);
        filteredItems = needle
            ? allItems.filter((item) => item._search.includes(needle))
            : allItems;

        if (filteredItems.length === 0) {
            listbox.innerHTML = `<div class="px-3 py-3 text-[13px] text-[#4A5568]">${escapeHtml(emptyText)}</div>`;
            activeIndex = -1;
            return;
        }

        const slice = filteredItems.slice(0, 120);
        listbox.innerHTML = slice
            .map((item, idx) => {
                const optId = `${listbox.id}-opt-${idx}`;
                return `
                    <div
                        id="${escapeHtml(optId)}"
                        role="option"
                        aria-selected="false"
                        data-vn-option-index="${idx}"
                        class="flex min-h-[44px] cursor-pointer items-center justify-between px-3 py-2 text-[13.5px] text-[#1A202C] hover:bg-[#F4F6F9] border-b border-[#F1F5F9] last:border-b-0"
                    >
                        <span class="truncate">${escapeHtml(item.name)}</span>
                        ${unitTypeBadge(item.unit_type)}
                    </div>
                `;
            })
            .join('');

        activeIndex = -1;
    };

    const loadAndOpen = async (query = '') => {
        if (input.disabled) return;
        isOpen = true;
        input.setAttribute('aria-expanded', 'true');
        listbox.classList.remove('hidden');

        if (allItems.length === 0 && !isLoading) {
            isLoading = true;
            hasError = false;
            setStatus('Đang tải danh mục hành chính...');
            listbox.innerHTML = '<div class="px-3 py-3 text-[13px] text-[#4A5568]">Đang tải dữ liệu...</div>';
            try {
                allItems = await getItems();
                setStatus('');
            } catch (err) {
                if (err?.name === 'AbortError') return;
                hasError = true;
                listbox.innerHTML = '<div class="px-3 py-3 text-[13px] text-[#B91C1C]">Không tải được danh mục địa giới.</div>';
                setStatus('Lỗi kết nối danh mục địa chỉ.', true, () => {
                    allItems = [];
                    loadAndOpen(input.value);
                });
                isLoading = false;
                return;
            }
            isLoading = false;
        }

        if (!hasError) {
            renderOptions(query);
        }
    };

    const chooseItem = (item) => {
        if (!item) return;
        input.value = item.name;
        if (clearBtn) clearBtn.classList.remove('hidden');
        onSelect(item);
        close();
    };

    input.addEventListener(
        'focus',
        () => {
            loadAndOpen('');
        },
        { signal }
    );

    input.addEventListener(
        'input',
        () => {
            if (clearBtn) {
                clearBtn.classList.toggle('hidden', input.value.trim() === '');
            }
            onClear();
            loadAndOpen(input.value);
        },
        { signal }
    );

    input.addEventListener(
        'keydown',
        (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    loadAndOpen(input.value);
                } else {
                    highlight(activeIndex + 1);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (isOpen) {
                    highlight(activeIndex <= 0 ? 0 : activeIndex - 1);
                }
            } else if (e.key === 'Home' && isOpen) {
                e.preventDefault();
                highlight(0);
            } else if (e.key === 'End' && isOpen) {
                e.preventDefault();
                highlight(filteredItems.length - 1);
            } else if (e.key === 'Enter' && isOpen) {
                if (activeIndex >= 0 && filteredItems[activeIndex]) {
                    e.preventDefault();
                    chooseItem(filteredItems[activeIndex]);
                } else if (filteredItems.length === 1) {
                    e.preventDefault();
                    chooseItem(filteredItems[0]);
                }
            } else if (e.key === 'Escape') {
                if (isOpen) {
                    e.preventDefault();
                    close();
                }
            } else if (e.key === 'Tab') {
                close();
            }
        },
        { signal }
    );

    listbox.addEventListener(
        'mousedown',
        (e) => {
            // Prevent input blur before click selects item
            const opt = e.target.closest?.('[data-vn-option-index]');
            if (!opt) return;
            e.preventDefault();
            const idx = Number(opt.dataset.vnOptionIndex);
            if (Number.isInteger(idx) && filteredItems[idx]) {
                chooseItem(filteredItems[idx]);
            }
        },
        { signal }
    );

    if (clearBtn) {
        clearBtn.addEventListener(
            'click',
            () => {
                input.value = '';
                clearBtn.classList.add('hidden');
                onClear();
                input.focus();
                loadAndOpen('');
            },
            { signal }
        );
    }

    document.addEventListener(
        'click',
        (e) => {
            if (!isOpen) return;
            if (!input.contains(e.target) && !listbox.contains(e.target) && (!clearBtn || !clearBtn.contains(e.target))) {
                close();
            }
        },
        { signal }
    );

    return {
        resetItems(newItems = []) {
            allItems = newItems;
            filteredItems = newItems;
            activeIndex = -1;
            hasError = false;
            setStatus('');
            close();
        },
        setStatus,
        close,
    };
}

export function initVnAddressSelectors(root = document) {
    const ac = new AbortController();
    const selectors = Array.from(root.querySelectorAll('[data-vn-address-selector]'));

    selectors.forEach((container) => {
        const provinceApi = container.dataset.provinceApi || '/api/vn-addresses/provinces';
        const wardApi = container.dataset.wardApi || '/api/vn-addresses/wards';

        const provCodeEl = container.querySelector('[data-vn-province-code]');
        const wardCodeEl = container.querySelector('[data-vn-ward-code]');
        const provNameEl = container.querySelector('[data-vn-province-name]');
        const wardNameEl = container.querySelector('[data-vn-ward-name]');
        const districtNameEl = container.querySelector('[data-vn-district-name]');

        const provInput = container.querySelector('[data-vn-province-input]');
        const provListbox = container.querySelector('[data-vn-province-listbox]');
        const provStatus = container.querySelector('[data-vn-province-status]');
        const provClear = container.querySelector('[data-vn-province-clear]');

        const wardInput = container.querySelector('[data-vn-ward-input]');
        const wardListbox = container.querySelector('[data-vn-ward-listbox]');
        const wardStatus = container.querySelector('[data-vn-ward-status]');
        const wardClear = container.querySelector('[data-vn-ward-clear]');

        const legacyBanner = container.querySelector('[data-vn-legacy-banner]');
        const legacySummary = container.querySelector('[data-vn-legacy-summary]');
        const twoLevelFields = container.querySelector('[data-vn-two-level-fields]');
        const switchBtn = container.querySelector('[data-vn-switch-two-level]');

        if (!provInput || !provListbox || !wardInput || !wardListbox || !provCodeEl || !wardCodeEl) {
            return;
        }

        const resetWardState = (enableWard = false) => {
            wardCodeEl.value = '';
            if (wardNameEl) wardNameEl.value = '';
            wardInput.value = '';
            wardInput.disabled = !enableWard;
            wardInput.placeholder = enableWard
                ? 'Gõ tìm Xã / Phường / Đặc khu...'
                : 'Chọn Tỉnh / Thành phố trước';
            if (wardClear) wardClear.classList.add('hidden');
            wardCombo.resetItems([]);
        };

        const enterTwoLevelMode = () => {
            container.dataset.legacyActive = '0';
            if (legacyBanner) legacyBanner.classList.add('hidden');
            if (twoLevelFields) twoLevelFields.classList.remove('hidden');
            if (districtNameEl) districtNameEl.value = '';
        };

        const enterLegacyMode = ({ province, district, ward }) => {
            container.dataset.legacyActive = '1';
            provCodeEl.value = '';
            wardCodeEl.value = '';
            if (provNameEl) provNameEl.value = province || '';
            if (wardNameEl) wardNameEl.value = ward || '';
            if (districtNameEl) districtNameEl.value = district || '';
            provInput.value = '';
            resetWardState(false);

            if (legacySummary) {
                legacySummary.textContent = [ward, district, province].filter(Boolean).join(', ');
            }
            if (legacyBanner) legacyBanner.classList.remove('hidden');
            if (twoLevelFields) twoLevelFields.classList.add('hidden');
        };

        const wardCombo = attachCombobox({
            input: wardInput,
            listbox: wardListbox,
            statusEl: wardStatus,
            clearBtn: wardClear,
            getItems: () => {
                const pCode = provCodeEl.value.trim();
                if (!pCode) return Promise.resolve([]);
                return fetchWards(wardApi, pCode, ac.signal);
            },
            onSelect: (item) => {
                wardCodeEl.value = item.code;
                if (wardNameEl) wardNameEl.value = item.name;
                if (districtNameEl) districtNameEl.value = '';
            },
            onClear: () => {
                wardCodeEl.value = '';
                if (wardNameEl) wardNameEl.value = '';
            },
            signal: ac.signal,
            emptyText: 'Không tìm thấy Xã / Phường / Đặc khu phù hợp.',
        });

        const provinceCombo = attachCombobox({
            input: provInput,
            listbox: provListbox,
            statusEl: provStatus,
            clearBtn: provClear,
            getItems: () => fetchProvinces(provinceApi, ac.signal),
            onSelect: (item) => {
                const changed = provCodeEl.value !== item.code;
                provCodeEl.value = item.code;
                if (provNameEl) provNameEl.value = item.name;
                if (districtNameEl) districtNameEl.value = '';
                if (changed) {
                    resetWardState(true);
                } else {
                    wardInput.disabled = false;
                }
                // Warm ward cache in background for snappy UX
                fetchWards(wardApi, item.code, ac.signal).catch(() => {});
            },
            onClear: () => {
                provCodeEl.value = '';
                if (provNameEl) provNameEl.value = '';
                resetWardState(false);
            },
            signal: ac.signal,
            emptyText: 'Không tìm thấy Tỉnh / Thành phố phù hợp.',
        });

        if (switchBtn) {
            switchBtn.addEventListener(
                'click',
                () => {
                    enterTwoLevelMode();
                    provCodeEl.value = '';
                    if (provNameEl) provNameEl.value = '';
                    provInput.value = '';
                    if (provClear) provClear.classList.add('hidden');
                    resetWardState(false);
                    provInput.focus();
                },
                { signal: ac.signal }
            );
        }

        // Sync with Checkout Step 1 saved-address radio buttons (both 2-level and legacy 3-level!)
        const form = container.closest('form');
        if (form && form.hasAttribute('data-checkout-step1')) {
            form.addEventListener(
                'change',
                (event) => {
                    const radio = event.target.closest?.('[data-saved-address]');
                    if (!radio) return;

                    const model = radio.dataset.addrModel || 'legacy_3level';
                    const pCode = radio.dataset.addrProvinceCode || '';
                    const wCode = radio.dataset.addrWardCode || '';
                    const pName = radio.dataset.addrProvince || '';
                    const wName = radio.dataset.addrWard || '';
                    const dName = radio.dataset.addrDistrict || '';

                    if (model === 'vn_2level' && pCode && wCode) {
                        enterTwoLevelMode();
                        provCodeEl.value = pCode;
                        if (provNameEl) provNameEl.value = pName;
                        provInput.value = pName;
                        if (provClear) provClear.classList.remove('hidden');

                        wardCodeEl.value = wCode;
                        if (wardNameEl) wardNameEl.value = wName;
                        wardInput.disabled = false;
                        wardInput.value = wName;
                        if (wardClear) wardClear.classList.remove('hidden');
                        wardCombo.resetItems([]);
                        provinceCombo.close();
                    } else {
                        enterLegacyMode({ province: pName, district: dName, ward: wName });
                    }
                },
                { signal: ac.signal }
            );
        }

        // Sync with Checkout Step 2 VAT profile quick-fill buttons
        if (form && form.hasAttribute('data-checkout-step2')) {
            form.addEventListener(
                'click',
                (event) => {
                    const btn = event.target.closest?.('[data-vat-profile-fill]');
                    if (!btn) return;
                    const pCode = btn.dataset.vpProvinceCode || '';
                    const wCode = btn.dataset.vpWardCode || '';
                    const pName = btn.dataset.vpProvinceName || '';
                    const wName = btn.dataset.vpWardName || '';

                    enterTwoLevelMode();
                    if (pCode && wCode) {
                        provCodeEl.value = pCode;
                        if (provNameEl) provNameEl.value = pName;
                        provInput.value = pName;
                        if (provClear) provClear.classList.remove('hidden');

                        wardCodeEl.value = wCode;
                        if (wardNameEl) wardNameEl.value = wName;
                        wardInput.disabled = false;
                        wardInput.value = wName;
                        if (wardClear) wardClear.classList.remove('hidden');
                        wardCombo.resetItems([]);
                    } else {
                        provCodeEl.value = '';
                        if (provNameEl) provNameEl.value = '';
                        provInput.value = '';
                        if (provClear) provClear.classList.add('hidden');
                        resetWardState(false);
                    }
                },
                { signal: ac.signal }
            );
        }
    });

    return () => {
        ac.abort();
    };
}
