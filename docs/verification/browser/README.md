# Báo cáo Browser QA & Hướng dẫn chạy lại (ElecWeb HUIT)

## 1. Xác minh Preview URL & Lerd Site Mapping (Read-Only Evidence)

- **Preview URL:** `http://elecweb-huit.test`
- **Kiểm chứng bằng `lerd which` và `realpath` (2026-12-01):**
  - `Site`: `elecweb-huit.test` (site mới đăng ký riêng, **không ghi đè/xóa** `elecweb.test` tại `/home/qdung/Lerd/ElecWeb` hay `my-laravel-app.test` tại `/home/qdung/Lerd/my-laravel-app`).
  - `Document root`: `/home/qdung/Desktop/BaoCao_MaNguonMo/project/ElecWeb/public`
  - `realpath`: `/home/qdung/Desktop/BaoCao_MaNguonMo/project/ElecWeb/public`
  - `Nginx config`: `/home/qdung/.local/share/lerd/nginx/conf.d/elecweb-huit.test.conf`
  - `PHP / Node`: PHP 8.5 (FPM), Node 24
  - `curl -sS -o /dev/null -w "%{http_code}" http://elecweb-huit.test/`: **HTTP 200**

---

## 2. Cách chạy lại Script QA (Reproducible)

Script nằm trong repo tại [`scripts/qa/browser-qa.mjs`](../../../scripts/qa/browser-qa.mjs), sử dụng trực tiếp `/usr/bin/google-chrome --headless=new` qua Chrome DevTools Protocol (CDP) và gửi sự kiện đầu vào thực (`Input.dispatchMouseEvent`, `Input.dispatchKeyEvent`), không cần cài thêm package/sudo:

```bash
# 1. Public Storefront + Compare + 6 viewports (read-only)
node scripts/qa/browser-qa.mjs http://elecweb-huit.test

# 2. Authenticated Customer + Checkout 3 bước + Account 9 menu + Admin 9 module (tự disable fixture sau khi chạy)
node scripts/qa/browser-e2e-auth.mjs http://elecweb-huit.test
# 3. Đo Predictive Search End-to-End 30 mẫu (Input.insertText -> MutationObserver + rAF) & Real Web Vitals (LCP/FCP/CLS)
node scripts/qa/predictive-and-vitals-qa.mjs http://elecweb-huit.test
```

Kết quả JSON chi tiết được ghi tại `docs/verification/browser/qa-results.json`, `docs/verification/browser/e2e-auth-results.json`, `docs/verification/browser/perf-a11y-extended-results.json`, và `docs/verification/browser/predictive-vitals-results.json`.

---

## 3. Kết quả kiểm thử thực tế (54 lượt: 9 trang × 6 viewport)

- **6 viewports đã đo:** `360px`, `390px`, `768px`, `1024px`, `1280px`, `1440px`.
- **9 trang trực tiếp đã đo:**
  - `/` (Home), `/c/semiconductors-mcu` (Catalog), `/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE` (PDP), `/compare?ids[]=25&ids[]=24&ids[]=22` (Compare 3 mã thật), `/cart` (Cart trống), `/tools`, `/login`, `/admin/login`, `/ui-kit`.
- **Kết quả tổng hợp (`qa-results.json`):**
  - `overflowFailures`: **0 / 54** (không tràn ngang toàn trang trên cả 6 viewport)
  - `consoleErrorPages`: **0 / 54**
  - `failedAssetPages` (HTTP >= 400): **0 / 54**
  - `brokenImagePages`: **0 / 54**
  - `h1Violations` (`h1Count !== 1`): **0 / 54**
  - `headerDomOver350`: **0 / 54** (`<header>` = 130 nodes trên Storefront; tổng DOM trang chủ = 705 nodes `< 1,500`)
  - `unexpectedIdleSpinners`: **0 / 54** (đã sửa lỗi `.ew-spinner` unlayered trong Tailwind 4 ghi đè `.hidden` phát hiện qua ảnh `pdp-1440.png` trước đó)
  - **JSON-LD & Canonical quan sát được trong DOM thực:**
    - `/`: 2 JSON-LD hợp lệ, `canonical = http://elecweb-huit.test`
    - `/c/semiconductors-mcu`: 2 JSON-LD hợp lệ, `canonical = http://elecweb-huit.test/c/semiconductors-mcu`
    - `/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE`: 2 JSON-LD hợp lệ, `canonical = http://elecweb-huit.test/p/stmicroelectronics/STLINK-V3MINIE/EW-TLS-STLINK-V3MINIE`
- **Kiểm thử tương tác bằng CDP Input thực (`realInputChecks`):**
  - `modalRealClickTabTrapEscRestore`: **true** (click chuột thật mở Modal -> 6 lần nhấn phím `Tab` thật đều giữ focus bên trong modal -> phím `Escape` thật đóng modal, gỡ scroll lock và khôi phục focus về nút mở).
  - `vatRealClickToggle`: **true** (click chuột thật chuyển `Có VAT` / `Chưa VAT` cập nhật giá hiển thị trực tiếp).
  - `catalogRealCompareFlow`: **true** (click chuột thật chọn 2 checkbox so sánh trên `/c/semiconductors-mcu` -> click chuột thật vào nút `[data-compare-submit]` điều hướng sang `/compare?ids[]=...`).
  - `mobileFilterDrawerRealInput`: **true** (ở viewport `360px`, click chuột thật mở Filter Drawer -> phím `Tab` thật giữ focus bên trong drawer -> phím `Escape` thật đóng drawer).

---

## 4. Kết quả Authenticated E2E QA (`e2e-auth-results.json`)

Chạy `node scripts/qa/browser-e2e-auth.mjs http://elecweb-huit.test` bằng tài khoản ephemeral `qa-user-<rand>@example.invalid` và `qa-admin-<rand>@example.invalid` (password CSPRNG giữ trong memory, không ghi log/disk; `finally` đã disable `is_active = false`, detach roles và xóa sessions đúng 2 ID `[5, 6]` của lần chạy):

- `overallPass`: **true** (`fatalError: null`)
- **Luồng Khách hàng (CDP Input thực):**
  - Đăng ký `/register` -> `/verify-email` (`customerRegistered: true`)
  - Mua từ PDP `STLINK-V3MINIE` -> `/cart` có 1 dòng (`cartPopulated: true`, `ovf=0` tại `1280px` và `390px`)
  - Checkout 3 bước: `/checkout?step=1` -> `step=2` -> `step=3` -> tạo đơn thật thành công `/order-confirmation/EW20261201-345TZO` (`orderCreated: true`)
  - Đủ 9 menu `/account/*` (`/account`, `profile`, `orders`, `boms`, `quotes`, `addresses`, `watchlist`, `rma`, `security`): **HTTP 200 & `ovf=0`** (`accountAll9Http200ZeroOverflow: true`, kiểm tra thêm `360px` cho `/account`)
- **Luồng Quản trị Admin (CDP Input thực):**
  - Đăng nhập `/admin/login` -> `/admin` (`adminLoggedIn: true`)
  - Đủ 9 module `/admin/*` (`/admin`, `products`, `categories`, `inventory`, `orders`, `quotes`, `rma`, `customers`, `promotions`, `roles`, `audit-logs`): **HTTP 200 & `ovf=0`** (`adminAll9ModulesHttp200ZeroOverflow: true`)
  - Mobile `360px` Admin Drawer: click chuột thật mở & phím `Escape` thật đóng (`mobileAdminDrawerRealInput: true`)

---

## 5. Kết quả Diagnostic Mở rộng (`perf-a11y-extended-results.json` — CHƯA phải nghiệm thu P8)

> **Lưu ý trung thực:** Các số liệu dưới đây chỉ là **diagnostic** để phát hiện lỗi sớm, **KHÔNG đủ tiêu chí nghiệm thu P8** (chưa tick P8).

- **Điều hướng & Canonical:**
  - Brand landing `/brands/stmicroelectronics`: HTTP 200, `canonical = http://elecweb-huit.test/brands/stmicroelectronics`.
  - Thanh nav "Ưu đãi HUIT" đã trỏ đúng ngữ nghĩa tới `/support#huit` (không đổi nghĩa sang danh mục devkit).
- **Predictive Search End-to-End 30 mẫu thực tế (`predictive-vitals-results.json`):**
  - Phương pháp: `Input.insertText` -> `debounce 200ms` -> `fetch /api/search/suggest` -> `MutationObserver` + `requestAnimationFrame` khi DOM suggest hiển thị.
  - Môi trường: Local Lerd PHP 8.5 + MySQL 8.4 (seeded catalog), Headless Chrome CDP, localhost network.
  - Kết quả (`30 / 30` mẫu thành công): `p50 = 246.4ms`, **`p95 = 250.6ms`** (`min = 238ms`, `max = 252.1ms`) — đạt mục tiêu `< 300ms` trên môi trường local.
- **Core Web Vitals qua `PerformanceObserver` thực (`predictive-vitals-results.json`):**
  - `catalog-1440`: `LCP = 188ms`, `FCP = 188ms`, `CLS = 0`.
  - `pdp-1440`: `LCP = 132ms`, `FCP = 132ms`, `CLS = 0`.
  - `home-1440` & `home-360`: `CLS = 0` (`LCP`/`FCP` trả `null` ở lượt điều hướng đầu tiên trong headless Chrome — ghi nhận trung thực, không bịa số).
  - A11y DOM trên 4 trang đo: `lang="vi"`, `hasSkipLink: true`, `hasMain: true`, `h1Count: 1`, `imgsMissingAlt: 0`, `unlabeledInputs: 0`.
- **BOM & RFQ Diagnostic:**
  - `POST /bom/import` (2 dòng `STLINK-V3MINIE`, `ESP32-C6-WROOM-1-N4`) -> `bomRowsMatched: 2` -> `POST /bom/add-to-cart` -> `/cart`.
  - `POST /account/quotes` -> `rfqRowsAfterSubmit: 1`.
- **6-viewport Auth Overflow (CHỈ kiểm tra 2 trang đại diện, chưa full 18 trang):**
  - `/account/security` & `/admin/products` đạt `overflowPx = 0` trên cả `360/390/768/1024/1280/1440`px.
- **Fixture Cleanup:** `disabled_ids: [7, 8]`, `disabled_count: 2` (chỉ disable đúng 2 tài khoản ephemeral của lần chạy).

---

## 6. Phần CHƯA xác minh (Phạm vi & Giới hạn trung thực)

1. **Carousel Trang chủ (mới thêm trên Hero) CHƯA có lượt Browser QA PASS:** Code CSS Grid chống CLS + bảo toàn focus (`carousel.js`, `home.blade.php`, `app.css`) và script kiểm thử 6 viewport + text zoom 125% + real Tab/Arrow/Home/End/Swipe (`scripts/qa/browser-qa.mjs`) đã hoàn tất và build Vite PASS (`423ms`), nhưng **tạm dừng chạy HTTP/Browser QA** do Core đang chuyển đổi Docker DB (app tạm HTTP 500). Tuyệt đối chưa coi Carousel QA là pass cho tới khi chạy lại trên môi trường Docker ổn định.
2. **Chưa chạy Lighthouse thực (Mobile + Desktop)** (`npx --yes lighthouse` dùng cache tạm) và **Home `LCP`/`FCP`** vẫn cần chạy lại sau bản sửa `Page.bringToFront` + paint trigger trong `scripts/qa/predictive-and-vitals-qa.mjs`; lab Lighthouse cũng không đo được field INP.
3. **Chưa kiểm toán WCAG 2.1 AA đầy đủ** (contrast tự động toàn site, screen-reader, và 6-viewport matrix cho toàn bộ 9 menu Account + 9 module Admin).
4. **Chưa test E2E Cart -> RFQ (`POST /account/quotes/from-cart`), Admin B2B Credit (`PATCH /admin/customers/{user}/credit`), PDP Pinout tab thực tế** trên sản phẩm có `pinout_image_path`, và **chưa chạy signed payment webhook callback** (thuộc test backend).
