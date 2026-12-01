const TYPE_CONFIG = {
    success: {
        border: 'border-[#157347]',
        bg: 'bg-[#E8F5E9]',
        text: 'text-[#157347]',
        symbol: '✓',
        role: 'status',
        autoDismiss: true,
    },
    warning: {
        border: 'border-[#B45309]',
        bg: 'bg-[#FEF3C7]',
        text: 'text-[#B45309]',
        symbol: '!',
        role: 'status',
        autoDismiss: true,
    },
    error: {
        border: 'border-[#B91C1C]',
        bg: 'bg-[#FEE2E2]',
        text: 'text-[#B91C1C]',
        symbol: '✕',
        role: 'alert',
        autoDismiss: false,
    },
    info: {
        border: 'border-[#0070C0]',
        bg: 'bg-[#EBF3FA]',
        text: 'text-[#004A85]',
        symbol: 'i',
        role: 'status',
        autoDismiss: true,
    },
};

function getContainer() {
    return document.getElementById('ew-toast-container');
}

export function showToast({ type = 'info', title = '', message = '', duration = 4500 } = {}) {
    const container = getContainer();
    if (!container) return null;

    const cfg = TYPE_CONFIG[type] || TYPE_CONFIG.info;
    const toast = document.createElement('div');
    toast.className = `pointer-events-auto flex items-start gap-2.5 rounded-[4px] border border-l-4 ${cfg.border} ${cfg.bg} px-3.5 py-2.5 shadow-[0_4px_12px_rgba(0,35,70,0.12)] text-[#1A202C] max-w-sm w-full`;
    toast.setAttribute('role', cfg.role);
    toast.setAttribute('data-toast-item', '');

    const iconBadge = document.createElement('span');
    iconBadge.className = `mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-current text-[11px] font-bold ${cfg.text}`;
    iconBadge.setAttribute('aria-hidden', 'true');
    iconBadge.textContent = cfg.symbol;

    const content = document.createElement('div');
    content.className = 'min-w-0 flex-1 text-[13px] leading-[18px]';

    if (title) {
        const titleEl = document.createElement('div');
        titleEl.className = `font-semibold ${cfg.text}`;
        titleEl.textContent = String(title);
        content.appendChild(titleEl);
    }

    if (message) {
        const msgEl = document.createElement('div');
        msgEl.className = 'text-[#1A202C] break-words';
        msgEl.textContent = String(message);
        content.appendChild(msgEl);
    }

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-[2px] text-[#4A5568] hover:bg-black/5 hover:text-[#1A202C]';
    closeBtn.setAttribute('aria-label', container.dataset.dismissLabel || 'Close notification');
    closeBtn.textContent = '×';

    let timerId = null;
    const dismiss = () => {
        if (timerId) clearTimeout(timerId);
        toast.remove();
    };

    closeBtn.addEventListener('click', dismiss, { once: true });

    toast.append(iconBadge, content, closeBtn);
    container.appendChild(toast);

    if (cfg.autoDismiss && duration > 0) {
        timerId = window.setTimeout(dismiss, duration);
    }

    return dismiss;
}

export function initToasts(root = document) {
    const ac = new AbortController();

    // Hydrate any server-rendered flash toasts
    const container = getContainer();
    if (container && !container.dataset.flashHydrated) {
        container.dataset.flashHydrated = 'true';
        container.querySelectorAll('[data-initial-toast]').forEach((node) => {
            showToast({
                type: node.dataset.toastType || 'info',
                title: node.dataset.toastTitle || '',
                message: node.dataset.toastMessage || '',
            });
            node.remove();
        });
    }

    // Declarative demo/trigger buttons
    root.addEventListener(
        'click',
        (event) => {
            const btn = event.target.closest('[data-toast-trigger]');
            if (!btn) return;
            showToast({
                type: btn.dataset.toastType || 'info',
                title: btn.dataset.toastTitle || '',
                message: btn.dataset.toastMessage || '',
            });
        },
        { signal: ac.signal }
    );

    return () => ac.abort();
}
