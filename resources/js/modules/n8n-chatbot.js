const STORAGE_HISTORY_KEY = 'elecweb.n8n_chat.history.v1';
const STORAGE_SESSION_KEY = 'elecweb.n8n_chat.session_id.v1';
const MAX_STORED_MESSAGES = 40;

function generateSessionId() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return `ew-${window.crypto.randomUUID().replace(/-/g, '')}`;
    }
    return `ew-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

function loadSessionId() {
    try {
        const existing = sessionStorage.getItem(STORAGE_SESSION_KEY);
        if (existing && /^[A-Za-z0-9\-_]{8,120}$/.test(existing)) {
            return existing;
        }
        const created = generateSessionId();
        sessionStorage.setItem(STORAGE_SESSION_KEY, created);
        return created;
    } catch {
        return generateSessionId();
    }
}

function saveSessionId(id) {
    try {
        sessionStorage.setItem(STORAGE_SESSION_KEY, id);
    } catch {
        // Ignore storage errors
    }
}

function loadHistory(welcomeMessage) {
    try {
        const raw = sessionStorage.getItem(STORAGE_HISTORY_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (Array.isArray(parsed) && parsed.length > 0) {
                return parsed.slice(-MAX_STORED_MESSAGES);
            }
        }
    } catch {
        // Ignore storage errors
    }
    return [{ role: 'assistant', text: welcomeMessage }];
}

function saveHistory(messages) {
    try {
        sessionStorage.setItem(STORAGE_HISTORY_KEY, JSON.stringify(messages.slice(-MAX_STORED_MESSAGES)));
    } catch {
        // Ignore storage errors
    }
}

/**
 * Safely render text with line breaks and clickable http(s) URLs without innerHTML XSS risk.
 */
function appendFormattedText(container, text) {
    const lines = String(text ?? '').split('\n');
    const urlPattern = /(https?:\/\/[^\s<>"']+)/g;

    lines.forEach((line, lineIdx) => {
        if (lineIdx > 0) {
            container.appendChild(document.createElement('br'));
        }

        const parts = line.split(urlPattern);
        parts.forEach((part) => {
            if (/^https?:\/\/[^\s<>"']+$/.test(part)) {
                const a = document.createElement('a');
                a.href = part;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.className = 'underline break-all hover:opacity-80';
                a.textContent = part;
                container.appendChild(a);
            } else if (part.length > 0) {
                container.appendChild(document.createTextNode(part));
            }
        });
    });
}

function createMessageElement(msg) {
    const wrapper = document.createElement('div');
    const isUser = msg.role === 'user';
    const isError = msg.role === 'error';

    wrapper.className = isUser ? 'flex justify-end' : 'flex justify-start';

    const bubble = document.createElement('div');
    if (isUser) {
        bubble.className = 'max-w-[85%] rounded-[10px] rounded-br-[2px] bg-[#004A85] px-3 py-2 text-white shadow-xs';
    } else if (isError) {
        bubble.className = 'max-w-[88%] rounded-[10px] rounded-bl-[2px] border border-[#FECACA] bg-[#FEF2F2] px-3 py-2 text-[#991B1B]';
    } else {
        bubble.className = 'max-w-[88%] rounded-[10px] rounded-bl-[2px] border border-[#E2E8F0] bg-white px-3 py-2 text-[#1A202C] shadow-xs';
    }

    appendFormattedText(bubble, msg.text);
    wrapper.appendChild(bubble);
    return wrapper;
}

function createTypingIndicator() {
    const wrapper = document.createElement('div');
    wrapper.className = 'flex justify-start';
    wrapper.setAttribute('data-chatbot-typing', 'true');

    const bubble = document.createElement('div');
    bubble.className = 'inline-flex items-center gap-1.5 rounded-[10px] rounded-bl-[2px] border border-[#E2E8F0] bg-white px-3 py-2 text-[12px] text-[#475569] shadow-xs';
    bubble.textContent = 'Đang tra cứu & phản hồi...';

    wrapper.appendChild(bubble);
    return wrapper;
}

export function initN8nChatbot(root = document) {
    const widget = root.querySelector('[data-n8n-chatbot]');
    if (!widget) {
        return () => {};
    }

    const endpoint = widget.getAttribute('data-endpoint') || '/api/chatbot/message';
    const welcome = widget.getAttribute('data-welcome') || 'Xin chào! Tôi có thể hỗ trợ gì cho bạn?';

    const toggleBtn = widget.querySelector('[data-chatbot-toggle]');
    const closeBtn = widget.querySelector('[data-chatbot-close]');
    const resetBtn = widget.querySelector('[data-chatbot-reset]');
    const panel = widget.querySelector('[data-chatbot-panel]');
    const messagesEl = widget.querySelector('[data-chatbot-messages]');
    const form = widget.querySelector('[data-chatbot-form]');
    const input = widget.querySelector('[data-chatbot-input]');
    const sendBtn = widget.querySelector('[data-chatbot-send]');
    const quickPromptBtns = Array.from(widget.querySelectorAll('[data-chatbot-prompt]'));

    if (!toggleBtn || !panel || !messagesEl || !form || !input || !sendBtn) {
        return () => {};
    }

    let sessionId = loadSessionId();
    let history = loadHistory(welcome);
    let isSending = false;
    let isOpen = false;

    const renderMessages = () => {
        messagesEl.textContent = '';
        history.forEach((msg) => {
            messagesEl.appendChild(createMessageElement(msg));
        });
        messagesEl.scrollTop = messagesEl.scrollHeight;
    };

    const setOpen = (open) => {
        isOpen = open;
        panel.classList.toggle('hidden', !open);
        panel.setAttribute('aria-hidden', open ? 'false' : 'true');
        toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            renderMessages();
            setTimeout(() => input.focus(), 40);
        }
    };

    const getCsrfToken = () => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    };

    const sendMessage = async (rawText) => {
        const text = String(rawText ?? '').trim();
        if (!text || isSending) {
            return;
        }

        isSending = true;
        sendBtn.disabled = true;
        input.value = '';
        input.style.height = 'auto';

        history.push({ role: 'user', text });
        saveHistory(history);
        renderMessages();

        const typingEl = createTypingIndicator();
        messagesEl.appendChild(typingEl);
        messagesEl.scrollTop = messagesEl.scrollHeight;

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    message: text,
                    session_id: sessionId,
                    page_url: window.location.href,
                }),
            });

            const data = await response.json().catch(() => ({}));

            if (data.session_id && typeof data.session_id === 'string') {
                sessionId = data.session_id;
                saveSessionId(sessionId);
            }

            if (!response.ok || !data.ok) {
                const errText = data.message || 'Không thể nhận phản hồi từ trợ lý AI. Vui lòng thử lại.';
                history.push({ role: 'error', text: errText });
            } else {
                history.push({ role: 'assistant', text: data.reply || 'Đã nhận phản hồi.' });
            }
        } catch {
            history.push({
                role: 'error',
                text: 'Mất kết nối mạng khi gửi tin nhắn tới trợ lý AI. Vui lòng thử lại.',
            });
        } finally {
            typingEl.remove();
            saveHistory(history);
            renderMessages();
            isSending = false;
            sendBtn.disabled = false;
            input.focus();
        }
    };

    const onToggle = () => setOpen(!isOpen);
    const onClose = () => setOpen(false);
    const onReset = () => {
        if (isSending) return;
        sessionId = generateSessionId();
        saveSessionId(sessionId);
        history = [{ role: 'assistant', text: welcome }];
        saveHistory(history);
        renderMessages();
    };
    const onSubmit = (e) => {
        e.preventDefault();
        sendMessage(input.value);
    };
    const onKeyDown = (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage(input.value);
        }
    };
    const onInputResize = () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 100)}px`;
    };
    const onEscape = (e) => {
        if (e.key === 'Escape' && isOpen) {
            setOpen(false);
            toggleBtn.focus();
        }
    };

    toggleBtn.addEventListener('click', onToggle);
    closeBtn?.addEventListener('click', onClose);
    resetBtn?.addEventListener('click', onReset);
    form.addEventListener('submit', onSubmit);
    input.addEventListener('keydown', onKeyDown);
    input.addEventListener('input', onInputResize);
    document.addEventListener('keydown', onEscape);

    const promptHandlers = quickPromptBtns.map((btn) => {
        const handler = () => {
            const prompt = btn.getAttribute('data-chatbot-prompt') || '';
            if (prompt) {
                sendMessage(prompt);
            }
        };
        btn.addEventListener('click', handler);
        return [btn, handler];
    });

    return () => {
        toggleBtn.removeEventListener('click', onToggle);
        closeBtn?.removeEventListener('click', onClose);
        resetBtn?.removeEventListener('click', onReset);
        form.removeEventListener('submit', onSubmit);
        input.removeEventListener('keydown', onKeyDown);
        input.removeEventListener('input', onInputResize);
        document.removeEventListener('keydown', onEscape);
        promptHandlers.forEach(([btn, handler]) => btn.removeEventListener('click', handler));
    };
}
