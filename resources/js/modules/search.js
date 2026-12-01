let omniboxSeq = 0;

/**
 * Shared Omnibox Predictive Search
 * - Debounce: 200ms
 * - Aborts stale in-flight fetch requests via AbortController + generation check
 * - Combobox ARIA: unique option IDs, aria-selected, aria-activedescendant
 * - Safe DOM rendering via textContent (never uses innerHTML for user/API data)
 */
export function initSearch(root = document) {
    const ac = new AbortController();
    const cleanups = [];

    root.querySelectorAll('[data-omnibox]').forEach((container) => {
        const input = container.querySelector('[data-omnibox-input]');
        const categorySelect = container.querySelector('[data-omnibox-category]');
        const dropdown = container.querySelector('[data-omnibox-dropdown]');
        if (!input || !dropdown) return;

        // Ensure unique listbox ID per omnibox instance
        const listboxId = dropdown.id || `ew-omnibox-listbox-${++omniboxSeq}`;
        dropdown.id = listboxId;
        input.setAttribute('aria-controls', listboxId);

        const endpoint = container.dataset.searchEndpoint || '';
        const debounceMs = Number(container.dataset.debounceMs || 200);
        const labels = {
            parts: container.dataset.labelParts || 'Mã linh kiện khớp',
            categories: container.dataset.labelCategories || 'Danh mục liên quan',
            brands: container.dataset.labelBrands || 'Nhà sản xuất',
            empty: container.dataset.labelEmpty || 'Không tìm thấy kết quả phù hợp',
            viewAll: container.dataset.labelViewAll || 'Xem tất cả kết quả cho',
        };

        let debounceTimer = null;
        let inflightController = null;
        let activeIndex = -1;
        let requestGen = 0;

        const cancelPending = () => {
            requestGen += 1;
            if (debounceTimer) {
                clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            if (inflightController) {
                inflightController.abort();
                inflightController = null;
            }
        };

        const setActiveOption = (options, nextIndex) => {
            activeIndex = nextIndex;
            options.forEach((opt, i) => {
                const isSelected = i === activeIndex;
                opt.setAttribute('aria-selected', String(isSelected));
                opt.classList.toggle('bg-[#EBF3FA]', isSelected);
            });

            if (activeIndex >= 0 && options[activeIndex]) {
                input.setAttribute('aria-activedescendant', options[activeIndex].id);
                options[activeIndex].scrollIntoView?.({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        const closeDropdown = ({ invalidate = true } = {}) => {
            if (invalidate) {
                cancelPending();
            }
            dropdown.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        };

        const openDropdown = () => {
            dropdown.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
        };

        const clearDropdown = () => {
            while (dropdown.firstChild) {
                dropdown.removeChild(dropdown.firstChild);
            }
        };

        const createGroupHeader = (text) => {
            const el = document.createElement('div');
            el.className = 'bg-[#F4F6F9] px-3 py-1.5 text-[11.5px] font-semibold uppercase tracking-wide text-[#4A5568] border-y border-[#D0D7DE] first:border-t-0';
            el.setAttribute('role', 'presentation');
            el.textContent = text;
            return el;
        };

        const renderResults = (query, data) => {
            clearDropdown();
            const parts = Array.isArray(data?.parts) ? data.parts : [];
            const categories = Array.isArray(data?.categories) ? data.categories : [];
            const brands = Array.isArray(data?.brands) ? data.brands : [];

            const hasAny = parts.length > 0 || categories.length > 0 || brands.length > 0;
            let optCounter = 0;

            const registerOption = (el) => {
                el.id = `${listboxId}-opt-${optCounter++}`;
                el.setAttribute('role', 'option');
                el.setAttribute('aria-selected', 'false');
                el.setAttribute('data-omnibox-option', '');
                return el;
            };

            if (!hasAny) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-4 text-[13px] text-[#4A5568]';
                empty.setAttribute('role', 'status');
                empty.textContent = labels.empty;
                dropdown.appendChild(empty);
            } else {
                if (parts.length > 0) {
                    dropdown.appendChild(createGroupHeader(labels.parts));
                    parts.slice(0, 6).forEach((item) => {
                        const link = registerOption(document.createElement('a'));
                        link.href = typeof item.url === 'string' && item.url.startsWith('/') ? item.url : '#';
                        link.className = 'flex items-center justify-between gap-3 px-3 py-2 text-[13px] hover:bg-[#EBF3FA] focus:bg-[#EBF3FA] focus:outline-none border-b border-[#D0D7DE]/60 last:border-b-0';

                        const left = document.createElement('div');
                        left.className = 'min-w-0 flex-1';

                        const mpnRow = document.createElement('div');
                        mpnRow.className = 'flex items-center gap-2';

                        const mpn = document.createElement('span');
                        mpn.className = 'ew-mono font-semibold text-[#0070C0]';
                        mpn.textContent = String(item.mpn || '');

                        const brand = document.createElement('span');
                        brand.className = 'text-[12px] text-[#4A5568] truncate';
                        brand.textContent = String(item.brand || '');

                        mpnRow.append(mpn, brand);

                        const desc = document.createElement('div');
                        desc.className = 'text-[12px] text-[#4A5568] truncate';
                        desc.textContent = String(item.description || '');

                        left.append(mpnRow, desc);

                        const right = document.createElement('div');
                        right.className = 'shrink-0 text-right ew-mono text-[12px]';

                        if (item.price_display) {
                            const price = document.createElement('div');
                            price.className = 'font-semibold text-[#1A202C]';
                            price.textContent = String(item.price_display);
                            right.appendChild(price);
                        }

                        if (item.stock_text) {
                            const stock = document.createElement('div');
                            stock.className = 'text-[#157347] text-[11.5px]';
                            stock.textContent = String(item.stock_text);
                            right.appendChild(stock);
                        }

                        link.append(left, right);
                        dropdown.appendChild(link);
                    });
                }

                if (categories.length > 0) {
                    dropdown.appendChild(createGroupHeader(labels.categories));
                    categories.slice(0, 4).forEach((cat) => {
                        const link = registerOption(document.createElement('a'));
                        link.href = typeof cat.url === 'string' && cat.url.startsWith('/') ? cat.url : '#';
                        link.className = 'flex items-center justify-between px-3 py-2 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] focus:bg-[#EBF3FA] focus:outline-none';

                        const name = document.createElement('span');
                        name.textContent = String(cat.name || '');
                        link.appendChild(name);

                        if (cat.count !== undefined) {
                            const count = document.createElement('span');
                            count.className = 'ew-mono text-[12px] text-[#4A5568]';
                            count.textContent = `(${cat.count})`;
                            link.appendChild(count);
                        }
                        dropdown.appendChild(link);
                    });
                }

                if (brands.length > 0) {
                    dropdown.appendChild(createGroupHeader(labels.brands));
                    brands.slice(0, 4).forEach((brand) => {
                        const link = registerOption(document.createElement('a'));
                        link.href = typeof brand.url === 'string' && brand.url.startsWith('/') ? brand.url : '#';
                        link.className = 'block px-3 py-2 text-[13px] text-[#1A202C] hover:bg-[#EBF3FA] focus:bg-[#EBF3FA] focus:outline-none';
                        link.textContent = String(brand.name || '');
                        dropdown.appendChild(link);
                    });
                }
            }

            // Footer link to full /search page
            const footer = registerOption(document.createElement('a'));
            const params = new URLSearchParams({ q: query });
            if (categorySelect?.value) params.set('category', categorySelect.value);
            footer.href = `/search?${params.toString()}`;
            footer.className = 'block border-t border-[#D0D7DE] bg-[#F4F6F9] px-3 py-2 text-[13px] font-semibold text-[#004A85] hover:bg-[#EBF3FA]';
            footer.textContent = `${labels.viewAll} "${query}" →`;
            dropdown.appendChild(footer);

            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');
            openDropdown();
        };

        const runQuery = async (query, expectedGen) => {
            if (expectedGen !== requestGen) return;

            if (query.length < 2) {
                closeDropdown({ invalidate: false });
                return;
            }

            // If no backend endpoint configured yet, check optional local JSON data script
            if (!endpoint) {
                const localPayload = container.querySelector('script[data-omnibox-demo]');
                if (localPayload && expectedGen === requestGen) {
                    try {
                        const raw = JSON.parse(localPayload.textContent || '{}');
                        const q = query.toLowerCase();
                        renderResults(query, {
                            parts: (raw.parts || []).filter(
                                (p) =>
                                    String(p.mpn || '').toLowerCase().includes(q) ||
                                    String(p.description || '').toLowerCase().includes(q)
                            ),
                            categories: (raw.categories || []).filter((c) =>
                                String(c.name || '').toLowerCase().includes(q)
                            ),
                            brands: (raw.brands || []).filter((b) =>
                                String(b.name || '').toLowerCase().includes(q)
                            ),
                        });
                    } catch {
                        closeDropdown({ invalidate: false });
                    }
                }
                return;
            }

            const controller = new AbortController();
            inflightController = controller;

            try {
                const url = new URL(endpoint, window.location.origin);
                url.searchParams.set('q', query);
                if (categorySelect?.value) {
                    url.searchParams.set('category', categorySelect.value);
                }

                const res = await fetch(url.toString(), {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                    credentials: 'same-origin',
                });

                if (expectedGen !== requestGen || controller.signal.aborted) {
                    return;
                }

                if (!res.ok) {
                    closeDropdown({ invalidate: false });
                    return;
                }

                const json = await res.json();
                if (expectedGen !== requestGen || controller.signal.aborted) {
                    return;
                }

                renderResults(query, json);
            } catch (err) {
                if (err?.name !== 'AbortError' && expectedGen === requestGen) {
                    closeDropdown({ invalidate: false });
                }
            } finally {
                if (inflightController === controller) {
                    inflightController = null;
                }
            }
        };

        const scheduleSearch = () => {
            // Immediately invalidate & abort any previous timer or in-flight request
            cancelPending();
            const query = input.value.trim();
            if (query.length < 2) {
                closeDropdown({ invalidate: false });
                return;
            }
            const myGen = requestGen;
            debounceTimer = window.setTimeout(() => {
                debounceTimer = null;
                runQuery(query, myGen);
            }, debounceMs);
        };

        input.addEventListener('input', scheduleSearch, { signal: ac.signal });

        if (categorySelect) {
            categorySelect.addEventListener(
                'change',
                () => {
                    if (input.value.trim().length >= 2) {
                        scheduleSearch();
                    }
                },
                { signal: ac.signal }
            );
        }

        input.addEventListener(
            'keydown',
            (event) => {
                if (event.key === 'Escape') {
                    // Always cancel in-flight requests even if dropdown hasn't opened yet
                    closeDropdown({ invalidate: true });
                    return;
                }

                if (dropdown.classList.contains('hidden')) return;
                const options = Array.from(dropdown.querySelectorAll('[data-omnibox-option]'));
                if (options.length === 0) return;

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    setActiveOption(options, (activeIndex + 1) % options.length);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    setActiveOption(options, activeIndex <= 0 ? options.length - 1 : activeIndex - 1);
                } else if (event.key === 'Enter' && activeIndex >= 0 && options[activeIndex]) {
                    event.preventDefault();
                    options[activeIndex].click();
                }
            },
            { signal: ac.signal }
        );

        document.addEventListener(
            'click',
            (event) => {
                if (!container.contains(event.target)) {
                    closeDropdown({ invalidate: true });
                }
            },
            { signal: ac.signal }
        );

        cleanups.push(() => {
            cancelPending();
        });
    });

    return () => {
        ac.abort();
        cleanups.forEach((fn) => fn());
    };
}
