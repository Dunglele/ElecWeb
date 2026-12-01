# Báo cáo Xác minh Giai đoạn 2 — UI Foundation (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ chỉnh sửa/tạo mới trong `resources/`, `lang/`, `public/images/`, `docs/verification/phase-2-ui.md` (và build output `public/build/` từ `npm run build`). Không đụng `routes/`, `config/`, `app/`, `database/`, `tests/`, `package.json`, `vite.config.js`, `KE_HOACH_TRIEN_KHAI.md`, `README.md`, hoặc `FrontEnd/`.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã xây dựng

### 1.1. Design Tokens, CSS & Brand Assets
- `resources/css/tokens.css`: Khai báo đầy đủ CSS Custom Properties theo `design.md` (`#004A85`, `#003366`, `#0070C0`, `#008037`, `#00662C`, `#E66E00`, màu nền/viền/chữ, trạng thái In Stock/Warn/Out/RoHS, `--font-sans` Inter/Roboto, `--font-mono` JetBrains Mono/Roboto Mono, `--container-max: 1440px`, sidebar widths, radius, shadow).
- `resources/css/app.css`: Cấu hình Tailwind CSS 4 `@theme`, thang chữ (`H1 26/34`, `H2 20/28`, `H3 16/24`, `Body 14/21`, `Table 13/18`), `.ew-container`, `.ew-mono` (`tabular-nums`), `.ew-skip-link`, `focus-visible` (`2px solid #0070C0`), `.ew-table` sticky header + sticky MPN column, scroll-lock, skeleton shimmer, spinner, admin sidebar desktop collapse (`256px` <-> `64px`), `overflow-x: clip` chống tràn ngang toàn trang.
- `public/images/elecweb-huit-logo.svg` và `public/images/elecweb-huit-logo-white.svg`: Logo vector nội bộ ElecWeb HUIT (không tạo ảnh marketing thừa).

### 1.2. Đa ngôn ngữ (`VI / EN`)
- `lang/vi/ui.php` và `lang/en/ui.php`: Từ điển giao diện cho Header 3 tầng, Utility Bar (VAT, VI/EN, VND/GBP khóa), Mega-Menu, Search, Buttons/Actions, Status Badges, Pagination, Checkout Stepper, Account 9 menus, Admin 9 modules, trang lỗi 403/404/500, Footer và nhãn Accessibility.

### 1.3. JavaScript tương tác nhẹ (ES Modules, không dùng `innerHTML` cho input/API)
- `resources/js/modules/focus-trap.js`: Focus trap `Tab`/`Shift+Tab`, đóng bằng `Escape`, khôi phục focus về phần tử kích hoạt.
- `resources/js/modules/overlay.js`: Quản lý Modal & Slide-over Drawer (`data-modal-open`, `data-drawer-open`, `data-overlay-close`), `body.ew-scroll-lock`, cập nhật `aria-expanded` & `aria-hidden`.
- `resources/js/modules/toast.js`: Hệ thống Toast 4 loại (`success`, `warning`, `error`, `info`), tự ẩn 4.5s (trừ `error`), hỗ trợ Laravel session flash và `window.ElecWeb.toast.show(...)`, dựng DOM an toàn bằng `textContent`.
- `resources/js/modules/prefs.js`: Quản lý VAT (`excl`/`incl`), ngôn ngữ (`vi`/`en`), tiền tệ (`VND` hoạt động, `GBP` khóa kèm cảnh báo chưa có nguồn tỷ giá — không tự bịa tỷ giá); cập nhật tức thì mọi `[data-price-excl]` trên trang và đồng bộ cookie `elecweb_vat` / `elecweb_locale` + optional server POST.
- `resources/js/modules/search.js`: Omnibox Predictive Search với debounce `200ms`, `AbortController` hủy request cũ, điều hướng bàn phím (`ArrowDown`/`ArrowUp`/`Enter`/`Escape`), dựng DOM an toàn bằng `textContent`.
- `resources/js/modules/mega-menu.js`: Render sẵn cấp 1–2 trong `<header>`, nạp động (lazy mount) danh mục con cấp 3 khi hover/focus từ JSON payload hoặc endpoint để giữ `<header>` nhẹ dưới 350 DOM nodes.
- `resources/js/modules/ui-controls.js`: Khóa chống click đúp + spinner (`form[data-submit-lock]`), Copy 1-click (`[data-copy]`), hiện/ẩn mật khẩu, Accordion (`[data-accordion-trigger]`), thu gọn Admin sidebar (`256px`/`64px`), highlight bậc giá PDP theo số lượng.
- `resources/js/app.js`: Bootstrap toàn bộ module và xuất `window.ElecWeb.reinit(root)` / `window.ElecWeb.destroy(root)` dùng `AbortController` để hủy listener cũ trước khi gắn lại khi partial update.

### 1.4. Blade UI Components (`resources/views/components/`)
- Cốt lõi: `icon.blade.php` (inline SVG system), `button.blade.php`, `input.blade.php`, `select.blade.php`, `checkbox.blade.php`, `badge.blade.php`, `table.blade.php`, `pagination.blade.php`, `skeleton.blade.php`, `empty-state.blade.php`, `modal.blade.php`, `drawer.blade.php`, `toast-container.blade.php`, `price.blade.php`, `breadcrumb.blade.php`.
- Responsive chuyên dụng: `compact-product-card.blade.php` (Catalog mobile `< 768px`), `pdp-buy-box.blade.php` (Tier Pricing + VAT sync), `checkout-summary-accordion.blade.php` (Accordion trên `< 1024px`, sticky card trên Desktop).

### 1.5. Layouts & Error Pages & UI Kit Showcase
- `resources/views/layouts/base.blade.php`
- `resources/views/layouts/storefront.blade.php` (Header 3 tầng + Mega-Menu + Mobile Nav Drawer + Footer)
- `resources/views/layouts/auth.blade.php` (Compact / Split card, `noindex, nofollow`)
- `resources/views/layouts/checkout.blade.php` (Header rút gọn + Stepper 3 bước, `noindex, nofollow`)
- `resources/views/layouts/account.blade.php` (Sidebar 240px đủ 9 menu + Mobile Drawer, `noindex, nofollow`)
- `resources/views/layouts/admin.blade.php` (Sidebar `#003366` 256px/64px đủ 9 module + Topbar 56px + Mobile Drawer, `noindex, nofollow`)
- Wrapper `<x-layouts.*>` tại `resources/views/components/layouts/{storefront,auth,checkout,account,admin}.blade.php` (hỗ trợ cả `@extends` và `<x-layouts.*>`).
- Trang lỗi: `resources/views/errors/403.blade.php`, `404.blade.php` (có ô tìm MPN trực tiếp), `500.blade.php` (có Request ID + Copy).
- Trang showcase demo: `resources/views/ui-kit.blade.php` (ghi nhận rõ dữ liệu fake demo minh họa GĐ 2).

---

## 2. Kiểm tra đã chạy & Kết quả thực tế

| Kiểm tra | Lệnh đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Production build Vite + Tailwind 4 (sau sửa review) | `npm run build` | **PASS** (exit 0, 366ms). Output: `public/build/assets/app-DjYmrS_0.css` (65.76 kB / gzip 14.81 kB), `public/build/assets/app-DODr1-_U.js` (21.87 kB / gzip 6.79 kB), `public/build/manifest.json`. |
| Kiểm tra không gọi `route()` chưa tồn tại | `grep -rn "route(" resources/views/` | **PASS**: Không có lời gọi `route()` trong các view/layout/component mới (chỉ có 2 dòng cũ trong `welcome.blade.php` nguyên bản). |
| Kiểm tra không dùng `innerHTML` trong JS | `grep -rn "innerHTML" resources/js/` | **PASS**: 0 lệnh gán `innerHTML` (chỉ có 1 dòng comment giải thích). |

### Các bản vá theo yêu cầu Review Codex (đã áp dụng)
1. **`resources/js/modules/prefs.js`**: Bọc `try/catch` toàn bộ `localStorage` (`safeStorageGet`/`safeStorageSet`) và `document.cookie` (`safeCookieGet`/`safeCookieSet`), fallback an toàn về cookie / thuộc tính `<html>` để không làm gãy quá trình `initAll()` khi trình duyệt chặn storage.
2. **`resources/js/modules/focus-trap.js` & `resources/js/modules/overlay.js`**: Quản lý stack overlay đúng ngữ nghĩa — tạm dừng (`pause`) trap của overlay bên dưới khi mở overlay lồng nhau (VD: Modal bên trong Drawer) để chỉ top-most overlay giữ focus và nhận `Escape`; khi đóng top overlay thì khôi phục focus về trigger bên dưới và `activate` lại trap lớp dưới; khi teardown (`initOverlays()` cleanup / `destroy()`) sẽ abort listeners, đóng và giải phóng toàn bộ traps/stack thuộc root, gỡ `body.ew-scroll-lock` và khôi phục focus đúng.
3. **`resources/js/modules/search.js`**: Gán unique `id` cho từng `[data-omnibox-option]`, cập nhật `aria-selected` và `aria-activedescendant` khi điều hướng `ArrowDown`/`ArrowUp`; tăng bộ đếm `requestGen` và `abort()` ngay khi input đổi, đổi danh mục, nhấn `Escape` hoặc click ra ngoài, kèm kiểm tra `expectedGen !== requestGen` sau `fetch`/`res.json()` để response cũ không thể mở lại dropdown.
4. **`resources/views/components/button.blade.php`**: Khi dùng `href` kết hợp `disabled` hoặc `loading`, loại bỏ thuộc tính `href` hoạt động, gắn `role="link" aria-disabled="true" tabindex="-1" pointer-events-none` (và `aria-busy="true"` + spinner khi `loading`) để không thể click chuột hoặc kích hoạt điều hướng.

---

## 3. Phần CHƯA xác minh (Giới hạn phiên UI độc lập — Chưa Browser QA)

1. **Chưa chạy Browser QA thực tế:** Chưa kiểm thử tương tác trực tiếp trên trình duyệt thật (nested drawer+modal focus/ESC, combobox keyboard `aria-activedescendant`, disabled link click, 6 viewport `360/390/768/1024/1280/1440`px).
2. **Chưa chạy PHP / Laravel server / Blade render thực tế** (do phiên backend đang xây dựng CSDL & routes, không chạy `php`/server/test theo ràng buộc).
3. **Chưa chạy kiểm thử Accessibility tự động / Lighthouse** (Performance, Accessibility, SEO, DOM node count thực tế sau render).
4. **Chưa có middleware backend đọc cookie `elecweb_locale` / `elecweb_vat` và chưa có API endpoint thật** cho Predictive Search (`/api/search/suggest`) hoặc lưu preferences.

---

## 4. Hợp đồng Tích hợp (Integration Contract) cho phiên Backend / Tích hợp

1. **Gắn route kiểm tra UI Kit (chỉ dev/staging):**
   ```php
   Route::view('/ui-kit', 'ui-kit');
   ```
2. **Cách dùng Layout (hỗ trợ cả 2 cú pháp):**
   - `@extends('layouts.storefront', ['title' => '...', 'cartCount' => 0, 'searchEndpoint' => '/api/search/suggest', 'prefsEndpoint' => '/preferences'])` + `@section('content')`
   - Hoặc `<x-layouts.storefront title="..." :cart-count="0">...</x-layouts.storefront>`
   - Tương tự cho `layouts.auth` (`split => true|false`), `layouts.checkout` (`step => 1|2|3`), `layouts.account` (`activeMenu => 'overview'|'profile'|'orders'|'boms'|'quotes'|'addresses'|'watchlist'|'rma'|'security'`), `layouts.admin` (`activeModule => 'dashboard'|'products'|'catalog'|'inventory'|'orders'|'rfq_rma'|'customers'|'promotions'|'rbac'`).
3. **Cookies Preferences:**
   - `elecweb_vat`: `'excl'` | `'incl'`
   - `elecweb_locale`: `'vi'` | `'en'`
   - Optional POST `data-prefs-endpoint`: nhận JSON `{ "vat_mode": "incl" }` hoặc `{ "locale": "en" }` kèm `X-CSRF-TOKEN`.
4. **Contract JSON cho Predictive Search (`data-search-endpoint`):**
   - Request: `GET {endpoint}?q={term}&category={slug}` (`Accept: application/json`)
   - Response JSON:
     ```json
     {
       "parts": [{ "mpn": "STM32F103C8T6", "brand": "ST", "description": "...", "price_display": "42.000 ₫", "stock_text": "1,420 Còn hàng", "url": "/p/st/stm32f103c8t6/ew-mcu-00103" }],
       "categories": [{ "name": "Bán dẫn & MCU", "count": 120, "url": "/c/ban-dan-mcu" }],
       "brands": [{ "name": "STMicroelectronics", "url": "/brands/stmicroelectronics" }]
     }
     ```
5. **Partial DOM Update:** Sau khi thay nội dung một vùng DOM bằng AJAX/HTMX/Fetch, gọi `window.ElecWeb.reinit(containerElement)` để tự hủy listener cũ và gắn lại listener an toàn.
