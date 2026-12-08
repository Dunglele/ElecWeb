/**
 * Admin CMS Carousel Media Upload (Cloudinary / Public Driver) & Reorder Controls
 * - Uploads via POST /admin/media/upload with CSRF + X-Idempotency-Key
 * - Handles 503 cloudinary_unavailable honestly (never fakes success, preserves existing image)
 * - Supports replace confirmation when an existing image is already set
 * - Supports Up/Down slide reorder buttons for POST /admin/cms/reorder
 */
export function initCmsMedia(root = document) {
    const ac = new AbortController();
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // 1. Async Cloudinary / Public Media Upload widgets
    root.querySelectorAll('[data-media-uploader]').forEach((box) => {
        const fileInput = box.querySelector('[data-media-file]');
        const uploadBtn = box.querySelector('[data-media-upload-btn]');
        const urlInput = box.querySelector('[data-media-url-input]');
        const assetIdInput = box.querySelector('[data-media-asset-id]');
        const previewImg = box.querySelector('[data-media-preview]');
        const statusEl = box.querySelector('[data-media-status]');
        const scope = box.dataset.mediaScope || 'cms_banner_desktop';
        const endpoint = box.dataset.mediaEndpoint || '/admin/media/upload';

        if (!fileInput || !uploadBtn) return;

        const setStatus = (msg, tone = 'info') => {
            if (!statusEl) return;
            statusEl.textContent = msg;
            statusEl.classList.remove('hidden', 'text-[#157347]', 'text-[#B91C1C]', 'text-[#92400E]', 'text-[#4A5568]');
            if (tone === 'ok') statusEl.classList.add('text-[#157347]');
            else if (tone === 'error') statusEl.classList.add('text-[#B91C1C]');
            else if (tone === 'warn') statusEl.classList.add('text-[#92400E]');
            else statusEl.classList.add('text-[#4A5568]');
        };

        uploadBtn.addEventListener(
            'click',
            async () => {
                const file = fileInput.files?.[0];
                if (!file) {
                    setStatus('Vui lòng chọn tệp ảnh JPG/PNG/WebP/AVIF trước khi tải lên.', 'warn');
                    return;
                }

                const existingUrl = (urlInput?.value || '').trim();
                if (existingUrl !== '' && box.dataset.confirmReplace === 'true') {
                    const ok = window.confirm('Ảnh hiện tại sẽ được thay thế bằng tệp mới sau khi lưu. Tiếp tục tải lên?');
                    if (!ok) return;
                }

                const idemKey = `ew-${scope}-${file.name}-${file.size}-${file.lastModified}`.slice(0, 120);
                const fd = new FormData();
                fd.append('file', file);
                fd.append('scope', scope);
                fd.append('idempotency_key', idemKey);

                uploadBtn.disabled = true;
                setStatus('Đang tải ảnh lên máy chủ...', 'info');

                try {
                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken(),
                            'X-Idempotency-Key': idemKey,
                        },
                        body: fd,
                        credentials: 'same-origin',
                    });

                    const payload = await res.json().catch(() => ({}));

                    if (res.status === 503 || payload?.code === 'cloudinary_unavailable') {
                        setStatus(
                            payload?.message || 'Cloudinary chưa được cấu hình (HTTP 503). Ảnh hiện tại được giữ nguyên.',
                            'warn'
                        );
                        return;
                    }

                    if (!res.ok || !payload?.asset?.secure_url) {
                        const errMsg =
                            payload?.message ||
                            Object.values(payload?.errors || {}).flat()[0] ||
                            `Tải ảnh thất bại (HTTP ${res.status}). Ảnh cũ được giữ nguyên.`;
                        setStatus(String(errMsg), 'error');
                        return;
                    }

                    if (urlInput) urlInput.value = payload.asset.secure_url;
                    if (assetIdInput && payload.asset.id) assetIdInput.value = String(payload.asset.id);
                    if (previewImg) {
                        previewImg.src = payload.asset.secure_url;
                        previewImg.classList.remove('hidden');
                    }
                    setStatus(
                        payload.replayed
                            ? 'Đã dùng lại ảnh trùng khớp (idempotent replay). Nhấn Lưu để áp dụng.'
                            : `Tải ảnh thành công (${payload.asset.width || '?'}×${payload.asset.height || '?'}). Nhấn Lưu để áp dụng.`,
                        'ok'
                    );
                } catch {
                    setStatus('Lỗi kết nối khi tải ảnh. Ảnh hiện tại được giữ nguyên.', 'error');
                } finally {
                    uploadBtn.disabled = false;
                }
            },
            { signal: ac.signal }
        );
    });

    // 2. CMS Carousel Reorder Up/Down buttons
    root.querySelectorAll('[data-cms-reorder-list]').forEach((list) => {
        list.addEventListener(
            'click',
            (event) => {
                const btn = event.target.closest('[data-move-dir]');
                if (!btn) return;
                const item = btn.closest('[data-cms-reorder-item]');
                if (!item) return;
                const dir = btn.dataset.moveDir;
                if (dir === 'up' && item.previousElementSibling) {
                    list.insertBefore(item, item.previousElementSibling);
                    btn.focus();
                } else if (dir === 'down' && item.nextElementSibling) {
                    list.insertBefore(item.nextElementSibling, item);
                    btn.focus();
                }
            },
            { signal: ac.signal }
        );
    });

    return () => ac.abort();
}
