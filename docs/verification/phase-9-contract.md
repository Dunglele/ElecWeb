
## Backend Catalog, Media (Cloudinary), CMS Carousel, PDP Related Products & P7 Compact UI Contracts

> **Phạm vi sở hữu:** Catalog / Media / CMS / Related / Backoffice (`agy` Catalog/Integrations). Tài liệu này **chỉ append**, không ghi đè mục Firebase Auth của Core worker.
> **Trạng thái credentials:** Cloudinary chưa cấu hình live credentials — toàn bộ upload test dùng `Http::fake()`, runtime thiếu credentials trả lỗi unavailable rõ ràng và **giữ nguyên ảnh cũ** (không fake thành công).

---

### 1. P7 Compact Payload Contracts cho UI Worker (đã có sẵn trên Backend)

#### 1.1. Product Cross-References (`P7-02`)
- **View edit (`GET /admin/products/{product}/edit`):** `$product` đã eager-load `crossReferences.relatedProduct.brand`.
- **Thêm (`POST /admin/products/{product}/cross-references`, quyền `products.update`):**
  - Payload: `related_product_id` (nullable int, cấm `=== $product->id`), `relation_type` (`direct_replacement|functional_equivalent|accessory|mating_connector|upgrade`), `target_brand_name` (nullable string <= 150), `target_mpn` (nullable string <= 120; bắt buộc nếu thiếu `related_product_id`), `compatibility_notes` (nullable string <= 500), `is_verified` (boolean, default `true`).
  - Redirect `/admin/products/{id}/edit` + flash `status` hoặc error bag `cross_reference`.
- **Xóa (`DELETE /admin/products/{product}/cross-references/{crossReference}`, quyền `products.update`):**
  - Kiểm tra `$crossReference->product_id === $product->id`, ghi `AuditLog`, redirect `/admin/products/{id}/edit`.

#### 1.2. RMA Multi-Step Transitions & Resolve (`P7-08`)
- **Chuyển bước (`POST /admin/rma/{rma}/transition`, quyền `rma.update`):**
  - Payload: `status` (`under_review|approved_awaiting_return|item_received|inspected|rejected`), `admin_notes` (nullable string <= 1000).
  - Kiểm tra state machine `RmaStatus::canTransitionTo()` **trong** `lockForUpdate()`.
- **Kết thúc (`POST /admin/rma/{rma}/resolve`, quyền `rma.approve`):**
  - Payload: `resolution` (`replace|refund|reject`), `restock` (boolean), `admin_notes` (nullable string <= 1000).
  - `refund` & `replace` **bắt buộc** RMA đang ở `inspected`; tạo work record gắn nhãn rõ (`Payment(refund_pending, is_mock=true)` hoặc `[WORK_RECORD:REPLACEMENT_FULFILLMENT_WORK_ORDER]`).

---

### 2. P9-02 / P9-03 — Cloudinary Signed Public Media Upload

- **Config riêng:** `config/media.php` (đọc `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER`, `MEDIA_PUBLIC_DRIVER=local|cloudinary`). **Tuyệt đối không** đọc/ghi `VITE_*` và không sửa `config/services.php`.
- **Migration additive:** `database/migrations/2026_12_07_000700_create_media_assets_table.php` — bảng `media_assets` (`provider`, `scope`, `public_id`, `asset_id`, `version`, `secure_url`, `width`, `height`, `bytes`, `format`, `mime_type`, `sha256`, `idempotency_key` unique, `uploaded_by`, `metadata_json`).
- **Phạm vi công khai duy nhất (`scope` whitelist):** `product_image`, `cms_banner_desktop`, `cms_banner_mobile`, `cms_article_image`.
  - **Bất biến bảo mật:** Tuyệt đối từ chối (HTTP `422`) mọi tài liệu riêng tư (xác minh HUIT/B2B, PO PDF, minh chứng RMA) — các tài liệu đó luôn giữ ở private disk `local`.
- **Endpoint tải ảnh Admin:**
  - `POST /admin/media/upload` (`name: admin.media.upload`)
  - Middleware: `auth`, CSRF, `throttle:20,1`, RBAC động theo scope (`product_image` yêu cầu `products.update` hoặc `products.create`; `cms_*` yêu cầu `cms.update` hoặc `cms.create` -> thiếu quyền trả `403`).
  - Request (`multipart/form-data`, hỗ trợ `Accept: application/json`):
    - `file` (required, `JPG|PNG|WebP|AVIF` kiểm tra **magic bytes + finfo**, dung lượng `<= 5 MB`, kích thước `32×32` .. `6000×6000`)
    - `scope` (required: `product_image|cms_banner_desktop|cms_banner_mobile|cms_article_image`)
    - `idempotency_key` (optional string <= 128 hoặc header `X-Idempotency-Key` — gắn khóa chặt theo `(actor_id, scope, key)` và kiểm tra `sha256` tệp: gửi lại cùng tệp trả `200 replayed=true`, tái sử dụng cùng khóa cho tệp khác trả **`409 Conflict` (`code: "idempotency_conflict"`)**, không bao giờ phát lại nhầm ảnh)
  - Response `201` (hoặc `200` khi idempotent replay):
    ```json
    {
      "asset": {
        "id": 10,
        "provider": "cloudinary",
        "scope": "cms_banner_desktop",
        "public_id": "elecweb-huit/cms/banner-1",
        "asset_id": "abc123",
        "version": "1733550000",
        "secure_url": "https://res.cloudinary.com/demo/image/upload/v1733550000/elecweb-huit/cms/banner-1.webp",
        "width": 1600,
        "height": 640,
        "bytes": 142000,
        "format": "webp",
        "srcset": "https://res.cloudinary.com/demo/image/upload/f_auto,q_auto,c_limit,w_400/v1733550000/elecweb-huit/cms/banner-1.webp 400w, ..."
      },
      "replayed": false
    }
    ```
  - Lỗi thiếu credentials Cloudinary hoặc lỗi mạng/timeout (`ConnectionException`): HTTP `503` `{ "message": "...", "code": "cloudinary_unavailable" | "cloudinary_upload_failed" }` (không tạo asset giả, giữ nguyên ảnh cũ).
  - Lỗi xung đột idempotency (cùng khóa khác tệp): HTTP `409` `{ "message": "...", "code": "idempotency_conflict" }`.
  - Lỗi ảnh/MIME/kích thước/scope: HTTP `422` JSON/Validation errors.
- **Helper tối ưu ảnh Cloudinary (`App\Services\Media\CloudinaryUrlHelper`):**
  - `transformUrl(?string $url, ?int $width = null): ?string` (chèn `f_auto,q_auto,c_limit,w_{width}` cho URL `https://res.cloudinary.com/...`; giữ nguyên URL cục bộ `/storage/...`).
  - `buildSrcset(?string $url, array $widths = [400, 800, 1200, 1600]): ?string`.

---

### 3. P9-04 / P9-05 — Admin CMS Carousel (`hero_banner`) & Reorder (Single Source)

- Tái sử dụng **duy nhất bảng `cms_contents`** (`type = 'hero_banner'`, metadata mở rộng lưu trong `metadata_json`, ảnh desktop lưu trong `image_path`).
- **Tạo / Cập nhật (`POST /admin/cms` — `cms.create`, `PUT /admin/cms/{cmsContent}` — `cms.update`):**
  - Các trường hiện có: `type`, `title`, `slug`, `summary`, `body`, `image_path`, `link_url`, `status` (`draft|published|archived`), `published_at`, `sort_order`.
  - Các trường mở rộng cho `hero_banner` (tùy chọn):
    - `desktop_image_file` (optional uploaded image — tải qua `CloudinarySignedUploadService` khi `MEDIA_PUBLIC_DRIVER=cloudinary`, hoặc `public` disk khi `local`; **nếu upload lỗi giữ nguyên `image_path` cũ!**)
    - `mobile_image_path` (optional safe URL/path) / `mobile_image_file` (optional uploaded image; giữ nguyên ảnh cũ khi lỗi)
    - `alt` (optional string <= 255)
    - `focal_point` (optional whitelist: `center|top|bottom|left|right|top-left|top-right|bottom-left|bottom-right` hoặc `NN% NN%`, mặc định `center`)
    - `cta_label` (optional string <= 80)
    - `secondary_cta_label` (optional string <= 80)
    - `secondary_cta_url` (optional safe URL — chặn `javascript:`/`data:`)
    - `badge_label` (optional string <= 80)
    - `desktop_asset_id` / `mobile_asset_id` (optional int `exists:media_assets,id` nếu UI upload trước qua `POST /admin/media/upload`)
- **Sắp xếp lại thứ tự (`POST /admin/cms/reorder`, quyền `cms.update`, `name: admin.cms.reorder`):**
  - Payload: `ids[]` (mảng ID `cms_contents` theo thứ tự mới, VD `[5, 2, 8]`) **HOẶC** `items[][id, sort_order]`.
  - Cập nhật `sort_order` nguyên tử trong `DB::transaction`, xóa cache `CmsReadService`, ghi `AuditLog` (`cms.reordered`). Hỗ trợ cả JSON (`200 { ok: true }`) và form redirect `/admin/cms`.
- **Dữ liệu truyền ra `storefront.home` (`$cmsCarouselSlides`):**
  - Mảng slide đã xuất bản (`status = 'published'`, `published_at <= now()`, sắp theo `sort_order ASC`):
    ```php
    [
      'id' => int,
      'slug' => string,
      'title' => string,
      'summary' => string,
      'alt' => string,                  // fallback về title
      'badge_label' => ?string,
      'image' => ?string,               // desktop transformed URL (f_auto,q_auto) hoặc local path
      'image_path' => ?string,          // raw safe desktop URL/path
      'desktop_image' => ?string,
      'desktop_srcset' => ?string,
      'mobile_image' => ?string,
      'mobile_srcset' => ?string,
      'width' => ?int,
      'height' => ?int,
      'focal_point' => string,          // CSS object-position value, e.g. 'center', '50% 30%'
      'cta_label' => ?string,
      'link' => string,                 // fallback '/search'
      'link_url' => ?string,
      'secondary_cta_label' => ?string,
      'secondary_cta_url' => ?string,
      'sort_order' => int,
    ]
    ```
  - Khi `$cmsCarouselSlides` rỗng (`[]`), UI giữ nguyên 3 slide curated mặc định phía trên Compact Technical Hero.

---

### 4. P9-06 / P9-07 — PDP Related Products (`$relatedProducts`)

- **Controller:** `App\Http\Controllers\Storefront\ProductController@show` -> truyền thêm `$relatedProducts` (`Illuminate\Support\Collection<int, Product>`) vào view `storefront.product`.
- **Service:** `App\Services\Catalog\RelatedProductsService::forProduct(Product $product, int $limit = 12): Collection`
  - **Giới hạn cứng:** tối đa `12` sản phẩm (cố gắng trả `8..12` sản phẩm khi catalog đủ; rỗng hoặc ít hơn nếu catalog thật sự ít hơn — không bao giờ bịa dữ liệu).
  - **Loại trừ tuyệt đối:** chính `$product->id`, sản phẩm `is_active = false`, `lifecycle_status = 'draft'`, thương hiệu `is_active = false`, trùng lặp ID, và các `related_product_id` đã hiển thị ở bảng `product_cross_references` (tách biệt hoàn toàn với danh sách linh kiện thay thế).
  - **Thứ tự ưu tiên kết hợp tồn kho (In-stock luôn đứng trước Out-of-stock):** (0) Cùng `category_id` & còn tồn -> (1) Cùng danh mục cha / nhóm schema `category_attributes` & còn tồn -> (2) Cùng `brand_id` & còn tồn -> (3) Sản phẩm active còn tồn khác -> (4..7) Dự phòng hết hàng theo đúng thứ tự nhóm để đủ ngưỡng `8..12`.
  - **Eager-loading:** Đã eager-load sẵn `brand`, `category`, `priceTiers`, `inventoryBalance`, `documents` và gắn sẵn `image_optimized_url` / `image_srcset` nếu ảnh đến từ Cloudinary — UI có thể tái sử dụng trực tiếp component product card (`x-compact-product-card` với Tier Pricing/MOQ/VAT/CTA mua).


---

## Backend Core Auth — Firebase Google OAuth2 (`P9-11`, `P9-12`) & RuntimeSettings (`P7-11`)

> **Phạm vi sở hữu:** Core Auth / Security / Commerce (`agy` Core). Mục này được append riêng vào cuối tài liệu, không chạm mục 1–4 của Catalog.
> **Trạng thái credentials:** Firebase chưa cấu hình live credentials — toàn bộ test dùng fake/ephemeral RSA-2048 X.509 verifier; runtime thiếu credentials trả trạng thái vô hiệu hóa trung thực (`enabled: false` / HTTP `503`), không giả lập đăng nhập thật.

---

### 5. P9-11 / P9-12 — Firebase Google OAuth2 Contract (dành cho UI Worker)

- **Config:** Mục `'firebase'` trong `config/services.php` (đọc `FIREBASE_GOOGLE_AUTH_ENABLED`, `FIREBASE_PROJECT_ID`, `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_AUTH_DOMAIN`, `FIREBASE_WEB_APP_ID`, `FIREBASE_CREDENTIALS` ngoài webroot, `FIREBASE_CHECK_REVOKED`). **Không dùng `VITE_*` cho bất kỳ bí mật nào; không lộ `FIREBASE_CREDENTIALS` ra client.**
- **Migration additive (`000900`):** `database/migrations/2026_12_07_000900_create_user_oauth_identities_table.php` — bảng `user_oauth_identities` với khóa duy nhất `UNIQUE(provider, project_id, provider_uid)` và `UNIQUE(user_id, provider, project_id)`.
- **Provider đăng ký riêng:** `App\Providers\FirebaseAuthServiceProvider` trong `bootstrap/providers.php` (không sửa `AppServiceProvider.php`).
- **Tài liệu xác minh kỹ thuật:** Kiểm tra đầy đủ chữ ký `RS256` + `kid` (Google X.509 cert cache theo `Cache-Control: max-age`), `aud === project_id`, `iss === https://securetoken.google.com/{project_id}`, `exp`/`iat`/`auth_time`, `sub` (UID), `firebase.sign_in_provider === 'google.com'`, `email_verified === true`, kiểm tra `users.is_active === true`, và kiểm tra thu hồi token/tài khoản bị khóa qua Firebase Admin SDK (community `kreait/firebase-php` hoặc JWT verifier) khi `FIREBASE_CHECK_REVOKED=true` & có `FIREBASE_CREDENTIALS`.

#### 5.1. Public Config Endpoint (Client khởi tạo Firebase Modular JS)
- **`GET /auth/firebase/config`** (`name: auth.firebase.config`, public, không yêu cầu auth)
- **Khi chưa bật / thiếu cấu hình:** HTTP `200`
  ```json
  {
    "enabled": false,
    "provider": "firebase_google",
    "reason": "Đăng nhập Google (Firebase) chưa được cấu hình thông tin kết nối trên môi trường hiện tại.",
    "web_config": null
  }
  ```
- **Khi đã bật đủ cấu hình public:** HTTP `200`
  ```json
  {
    "enabled": true,
    "provider": "firebase_google",
    "reason": null,
    "persistence": "in_memory",
    "sign_out_after_handshake": true,
    "web_config": {
      "apiKey": "...",
      "authDomain": "...",
      "projectId": "...",
      "appId": "..."
    }
  }
  ```
  *(UI dùng `dynamic import` cho Firebase Modular JS chỉ khi `enabled === true` hoặc khi người dùng bấm nút Google; đặt `setPersistence(auth, inMemoryPersistence)`, gọi `signOut(auth)` ngay sau khi đổi token sang Laravel session, hỗ trợ popup desktop & redirect fallback trên mobile, không lưu ID token vào `localStorage`.)*

#### 5.2. Đăng nhập / Đăng ký Khách hàng bằng Firebase Google ID Token
- **`POST /auth/firebase/google`** (`name: auth.firebase.google`, middleware: `guest`, CSRF `X-CSRF-TOKEN`, `throttle:10,1`)
- **Request JSON:**
  ```json
  {
    "id_token": "<Firebase ID JWT>",
    "remember": false,
    "redirect": "/account"
  }
  ```
- **Responses:**
  - **Đăng nhập / tạo tài khoản khách hàng mới thành công (`200`):**
    ```json
    {
      "status": "authenticated",
      "redirect": "/account",
      "created": false,
      "user": { "id": 12, "name": "Nguyen Van A", "email": "a@gmail.com" }
    }
    ```
    *(Bất biến: Tài khoản tạo mới LUÔN là `account_type = 'individual'`, không tự gán vai trò Admin, không tự xác minh HUIT/B2B; thực hiện `session()->regenerate()`, hợp nhất giỏ vãng lai Guest Cart Merge, và lọc `redirect` an toàn nội bộ.)*
  - **Tài khoản đã bật 2FA (`200` — bảo toàn hoàn toàn Laravel 2FA):**
    ```json
    {
      "status": "two_factor_required",
      "redirect": "/two-factor-challenge"
    }
    ```
  - **Email đã tồn tại nhưng chưa liên kết Google (`409` — CẤM gộp tự động chỉ theo email):**
    ```json
    {
      "status": "error",
      "code": "account_link_required",
      "message": "Email này đã có tài khoản trên ElecWeb HUIT. Vui lòng đăng nhập bằng mật khẩu hiện có và liên kết Google trong Cài đặt Bảo mật."
    }
    ```
  - **Tài khoản bị khóa / token bị thu hồi (`403`):** `{ "status": "error", "code": "account_disabled" | "token_revoked", "message": "..." }`
  - **Token không hợp lệ / hết hạn / sai project / không phải Google / email chưa xác thực (`401` hoặc `422`):** `{ "status": "error", "code": "invalid_firebase_token" | "unverified_email" | "invalid_provider", "message": "..." }`
  - **Tính năng đang tắt / thiếu credentials (`503`):** `{ "status": "error", "code": "firebase_google_disabled", "message": "..." }`

#### 5.3. Liên kết & Hủy liên kết Google tường minh trong Cài đặt Bảo mật (Re-Auth bắt buộc)
- **`POST /account/security/oauth/google/link`** (`name: account.security.oauth.google.link`, middleware: `auth`, CSRF, `throttle:10,1`)
  - Request JSON: `{ "current_password": "...", "id_token": "<Firebase ID JWT>" }`
  - Quy tắc: Bắt buộc xác nhận đúng `current_password` của tài khoản đang đăng nhập + email từ Google ID token phải khớp email tài khoản hiện tại (`422 email_mismatch` nếu lệch) + khóa giao dịch chống race (`409 identity_already_linked` nếu UID đã gắn cho user khác hoặc user đã liên kết).
  - Response `200`: `{ "status": "linked", "provider": "firebase_google", "email": "..." }`
- **`DELETE /account/security/oauth/google/link`** (`name: account.security.oauth.google.unlink`, middleware: `auth`, CSRF, `throttle:10,1`)
  - Request JSON: `{ "current_password": "..." }`
  - Response `200`: `{ "status": "unlinked", "provider": "firebase_google" }`

#### 5.4. Đăng xuất đồng bộ (`POST /logout` & `POST /admin/logout`)
- Laravel session là nguồn xác thực duy nhất (`authoritative`).
- Khi gọi `POST /logout` (hoặc `POST /admin/logout`), backend vô hiệu hóa session + xoay CSRF token và gắn flash `firebase_sign_out = true` cùng header `X-ElecWeb-Firebase-SignOut: 1` (nếu request JSON trả `{ "ok": true, "firebase_sign_out": true, "redirect": "/" }`) để client gọi `signOut(auth)` nếu Firebase Auth từng được khởi tạo, tránh tự đăng nhập lại.
- **Tuyệt đối không ghi log `id_token`** ở bất kỳ log/audit/error payload nào.

---

### 6. P7-11 — Core `RuntimeSettings` Consumer Status
- `CartService` và `CheckoutService` (gồm cả luồng RFQ `evaluateApprovedRfq` & `placeOrderFromApprovedRfq`) đã đọc trực tiếp `RuntimeSettings::value()` cho `esd_packaging_fee`, `cod_max_order_amount` (fallback `config('commerce.cod_max_amount')`), và `default_vat_rate` (giữ nguyên `vat_rate` tường minh của từng sản phẩm; fallback về `config('commerce.*')` khi xóa DB override).
