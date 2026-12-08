# ADR-0004: Tích hợp Đăng nhập Google OAuth2 qua Firebase Authentication (Laravel Session Authoritative)

- **Trạng thái:** Accepted (Khóa trước khi hoàn thiện & kiểm chứng `P9-11`, `P9-12`)
- **Ngày chốt:** 2026-12-07
- **Phạm vi:** `user_oauth_identities`, `config/services.php`, `App\Providers\FirebaseAuthServiceProvider`, `App\Services\Auth\FirebaseAuthService`, `App\Services\Auth\KreaitFirebaseIdTokenVerifier`, `App\Http\Controllers\Auth\FirebaseAuthController`, `App\Http\Controllers\Auth\LoginController`, `App\Http\Controllers\Admin\AdminLoginController`, `resources/js/modules/firebase-auth.js`, `resources/views/auth/login.blade.php`, `resources/views/account/security.blade.php`

---

## 1. Bối cảnh & Mục tiêu

ElecWeb HUIT hỗ trợ đăng nhập tài khoản bằng mật khẩu nội bộ kết hợp 2FA (Email OTP / TOTP), phân quyền RBAC quản trị, xác minh sinh viên/giảng viên HUIT và doanh nghiệp B2B. Để tối ưu trải nghiệm đăng nhập nhanh cho **khách hàng cá nhân** mà vẫn giữ nguyên toàn bộ các bất biến bảo mật hiện hữu, dự án bổ sung luồng **Google OAuth2 thông qua Firebase Authentication**.

Các yêu cầu bắt buộc cần giải quyết dứt điểm:
1. **Không phá vỡ nguồn xác thực duy nhất:** Phiên Laravel (`auth` guard + cookie session `HttpOnly`/`SameSite=Lax`) phải là **nguồn sự thật duy nhất (single authoritative auth source)**. Không biến ứng dụng thành mô hình SPA giữ JWT lâu dài trên trình duyệt.
2. **Không lộ bí mật phía client và không phình initial bundle:** Không dùng biến `VITE_*` chứa khóa bí mật; không nạp SDK Firebase vào gói JS khởi tạo trang chủ nếu người dùng chưa dùng hoặc tính năng đang tắt.
3. **Không dùng crypto JWT tự chế & minh bạch nguồn gốc SDK PHP:** Phía server sử dụng thư viện cộng đồng được duy trì ổn định `kreait/firebase-php` (`^8.8.0`) và `kreait/firebase-tokens` / `lcobucci/jwt` (ghi nhận rõ đây là **community SDK**, **không phải** Google official PHP SDK).
4. **Chống chiếm đoạt tài khoản (Account Takeover / Privilege Escalation):** Cấm tuyệt đối việc gộp tài khoản ngầm chỉ dựa trên trùng email; cấm cấp tự động quyền Admin RBAC hay tự động xác minh HUIT/B2B qua Google; bảo toàn 100% bước thách thức 2FA của Laravel.
5. **Trung thực khi thiếu credentials (Fail-Closed):** Khi chưa cấu hình thông tin Firebase hoặc đặt `FIREBASE_GOOGLE_AUTH_ENABLED=false`, hệ thống vô hiệu hóa trung thực (`enabled: false` / HTTP `503`), tuyệt đối không giả lập đăng nhập thành công.

---

## 2. Quyết định Kiến trúc

### 2.1. Kiến trúc phía Client (Firebase Modular JS)

- **Khởi tạo lười (Dynamic Import):** Trình duyệt gọi `GET /auth/firebase/config` (công khai, chỉ trả `apiKey`, `authDomain`, `projectId`, `appId` khi `enabled === true`). Module `resources/js/modules/firebase-auth.js` chỉ gọi `import('firebase/app')` và `import('firebase/auth')` khi tính năng được bật và người dùng bấm nút đăng nhập/liên kết Google (hoặc khi hoàn tất callback chuyển hướng đang chờ).
- **Trạng thái bộ nhớ (`inMemoryPersistence`) & Xóa phiên client ngay sau handshake:**
  - Luôn đặt `setPersistence(auth, inMemoryPersistence)`.
  - Desktop sử dụng `signInWithPopup(auth, provider)` (với `prompt: 'select_account'`), tự động chuyển dự phòng sang `signInWithRedirect` khi trình duyệt chặn popup (`auth/popup-blocked`) hoặc trên trình duyệt di động (`Android|iPhone|iPad|iPod|Mobile`).
  - Riêng luồng liên kết tài khoản ở `/account/security` (có `current_password`) chỉ dùng popup để không bao giờ phải lưu mật khẩu qua bước chuyển hướng.
  - Ngay sau khi gửi `id_token` sang Laravel endpoint có bảo vệ CSRF (`X-CSRF-TOKEN`) để đổi sang phiên Laravel, client gọi `signOut(auth)` trong khối `finally`.
- **Cấm lưu `id_token` ở `localStorage` / `sessionStorage`:** `id_token` chỉ tồn tại ngắn hạn trong biến bộ nhớ cục bộ của hàm handshake và bị hủy ngay sau yêu cầu HTTP.

### 2.2. Xác thực mật mã phía Server (`kreait/firebase-php` — Community SDK)

- **Ghi nhận minh bạch thư viện:** Hệ thống sử dụng `kreait/firebase-php` (`^8.8.0`) và `kreait/firebase-tokens` (`^5.6`) + `lcobucci/jwt` — đây là **SDK cộng đồng (community-maintained SDK)**, **không phải** SDK chính thức từ Google. Không tự viết mã xác thực chữ ký RSA/JWT thủ công.
- **Chuẩn xác thực bắt buộc đối với mọi Firebase ID Token (`KreaitFirebaseIdTokenVerifier`):**
  1. **Chữ ký `RS256` + `kid`:** Kiểm tra chữ ký bằng chứng thư công khai X.509 của Google tại `https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com`, cache vào Laravel Cache store thông qua adapter PSR-6 (`LaravelPsr6CachePool` + `WithPsr6Cache`) và tôn trọng thời hạn `Cache-Control: max-age`.
  2. **Audience (`aud`):** Bắt buộc khớp chính xác `FIREBASE_PROJECT_ID`.
  3. **Issuer (`iss`):** Bắt buộc khớp chính xác `https://securetoken.google.com/{FIREBASE_PROJECT_ID}`.
  4. **Thời gian hiệu lực (`exp`, `iat`, `auth_time`):** Bắt buộc tồn tại và hợp lệ với sai số đồng hồ giới hạn (`FIREBASE_CLOCK_LEEWAY_SECONDS`, giới hạn `0..300` giây, mặc định `60`).
  5. **Định danh (`sub`):** Không rỗng, tối đa 128 ký tự (Firebase UID).
  6. **Nhà cung cấp (`firebase.sign_in_provider`):** Bắt buộc bằng `'google.com'` (từ chối email/password, phone, anonymous... với HTTP `422 invalid_provider`).
  7. **Email đã xác thực (`email_verified`):** Bắt buộc `=== true` và là địa chỉ email hợp lệ (từ chối với HTTP `422 unverified_email`).
- **Chính sách kiểm tra trạng thái tài khoản & thu hồi token (Revocation Policy):**
  - Kiểm tra `users.is_active === true` trong giao dịch DB có khóa dòng (`lockForUpdate()`); tài khoản nội bộ bị khóa trả `403 account_disabled`.
  - Khi `FIREBASE_CHECK_REVOKED=true`: bắt buộc có tệp service account JSON hợp lệ tại `FIREBASE_CREDENTIALS` nằm **ngoài thư mục `public/`**; nếu thiếu hoặc đặt sai vị trí trong webroot sẽ fail-closed (`503 firebase_google_disabled`). Khi hợp lệ, `Kreait\Firebase\Factory` (cùng `withVerifierCache`) gọi `verifyIdToken($idToken, true, $leeway)` để kiểm tra `tokensValidAfterTime` (`403 token_revoked`) và kiểm tra trạng thái `disabled` trên Firebase (`403 account_disabled`).

### 2.3. Liên kết Danh tính, Phân quyền & Chống Account Takeover

- **Ràng buộc dữ liệu (`user_oauth_identities`):**
  - Khóa duy nhất `UNIQUE(provider, project_id, provider_uid)` bảo đảm một Firebase Google UID thuộc một dự án chỉ gắn với tối đa 1 tài khoản ElecWeb.
  - Khóa duy nhất `UNIQUE(user_id, provider, project_id)` bảo đảm một tài khoản ElecWeb chỉ liên kết tối đa 1 định danh Google trong cùng dự án.
- **Bất biến chỉ dành cho Khách hàng (Customer-Only Provisioning):**
  - Người dùng đăng nhập Google lần đầu (chưa có liên kết và chưa tồn tại email) chỉ được tạo với `account_type = 'individual'`, mật khẩu ngẫu nhiên độ entropy cao (`Str::password(40)`), **không** gán bất kỳ vai trò Admin RBAC nào, **không** tự đặt `huit_verified_at` hoặc `b2b_verified_at`.
  - Tài khoản Admin **không** dùng Google để vượt cổng `/admin/login`.
- **Cấm gộp tài khoản ngầm theo Email (Anti-Account-Takeover):**
  - Nếu Google UID chưa liên kết nhưng `users.email` đã tồn tại trong hệ thống, backend **từ chối dứt khoát** bằng HTTP `409 Conflict` (`code: "account_link_required"`), ghi `audit_logs` (`auth.firebase_google_link_required`) và hướng dẫn người dùng đăng nhập bằng mật khẩu hiện có.
  - Việc liên kết tài khoản có sẵn chỉ thực hiện tường minh tại `/account/security` (`POST /account/security/oauth/google/link`), bắt buộc:
    1. Phiên đã đăng nhập (`auth` middleware) + CSRF + rate limit `throttle:10,1`.
    2. Xác nhận đúng `current_password` bằng `Hash::check` (Re-Auth).
    3. Email từ Google ID token đã xác thực phải khớp không phân biệt hoa thường với `user.email` (`422 email_mismatch` nếu lệch).
    4. Khóa giao dịch `DB::transaction` + `lockForUpdate()` + bắt `UniqueConstraintViolationException` chống race condition (`409 identity_already_linked` / `409 already_linked`).
  - Hủy liên kết (`DELETE /account/security/oauth/google/link`) cũng bắt buộc `auth`, CSRF, `throttle:10,1` và xác nhận `current_password`.

### 2.4. Bảo toàn 2FA, Guest Cart Merge, Redirect An toàn & Đồng bộ Đăng xuất

- **Bảo toàn Laravel 2FA:** Nếu tài khoản đã liên kết đang bật `two_factor_enabled = true`, `POST /auth/firebase/google` **không** gọi `Auth::login()`; thay vào đó khởi tạo challenge 2FA giống hệt luồng đăng nhập mật khẩu và trả `200 { "status": "two_factor_required", "redirect": "/two-factor-challenge" }`.
- **Tái tạo phiên & Hợp nhất giỏ hàng:** Sau khi xác thực hoàn tất (không có 2FA), backend gọi `Auth::login($user, $remember)`, `session()->regenerate()`, hợp nhất giỏ vãng lai (`CartService::mergeGuestCartIntoUser`) và làm sạch `redirect` bằng `AuthService::sanitizeRedirect()` (chặn URL tuyệt đối như `https://evil.example` và protocol-relative `//evil.example`).
- **Đăng xuất đồng bộ (`POST /logout` & `POST /admin/logout`):**
  - Vô hiệu hóa phiên Laravel (`Auth::logout()`, `session()->invalidate()`, `session()->regenerateToken()`).
  - Gắn flash `firebase_sign_out = true` (xuất ra `data-firebase-sign-out="true"` trên `<body>`) và header `X-ElecWeb-Firebase-SignOut: 1`.
  - Nếu request yêu cầu JSON (`Accept: application/json`), trả `200 { "ok": true, "firebase_sign_out": true, "redirect": "..." }` kèm header `X-ElecWeb-Firebase-SignOut: 1`.
- **Không ghi log `id_token`:** Raw `id_token` tuyệt đối không được ghi vào `audit_logs`, ứng dụng log, hoặc nội dung lỗi HTTP trả về client.

### 2.5. Tách biệt Biến môi trường & Quy trình Rollback sạch

- **Tách biệt ENV:**
  - Public Web Config (`FIREBASE_PROJECT_ID`, `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_AUTH_DOMAIN`, `FIREBASE_WEB_APP_ID`): chỉ dùng cho cấu hình ứng dụng web công khai, chỉ phát qua `GET /auth/firebase/config` khi tính năng bật; không dùng tiền tố `VITE_*` cho bí mật.
  - Private Server Secret (`FIREBASE_CREDENTIALS`): đường dẫn tệp JSON service account nằm **ngoài** thư mục `public/` (ví dụ `storage/app/private/firebase-service-account.json` được gitignore), tuyệt đối không trả ra API hay Blade view.
- **Rollback tức thì và sạch:**
  - Đặt `FIREBASE_GOOGLE_AUTH_ENABLED=false` (mặc định trong `.env.example`): lập tức vô hiệu hóa nút Google trên UI, `GET /auth/firebase/config` trả `enabled: false`, các endpoint `POST /auth/firebase/google` và `POST /account/security/oauth/google/link` trả `503 firebase_google_disabled`, trong khi luồng đăng nhập/đăng ký mật khẩu & 2FA tiếp tục hoạt động bình thường.
  - Migration `2026_12_07_000900_create_user_oauth_identities_table.php` mang tính cộng thêm thuần túy (`additive`), có `down()` xóa sạch bảng `user_oauth_identities` mà không ảnh hưởng bảng `users` hay dữ liệu thương mại.

---

## 3. Hệ quả & Tiêu chí Kiểm chứng

- **Ưu điểm:** Bảo toàn tuyệt đối mô hình session tập trung của Laravel, loại bỏ rủi ro XSS đánh cắp token từ `localStorage`, ngăn account takeover theo email, giữ nguyên 2FA/RBAC/HUIT/B2B và giảm tải bundle JS ban đầu.
- **Đánh đổi:** Người dùng đã có tài khoản email trước đó phải thực hiện thêm 1 bước liên kết tường minh trong `/account/security` kèm mật khẩu hiện tại thay vì đăng nhập 1 chạm ngay lần đầu — đây là đánh đổi chủ đích vì an toàn tài khoản.
- **Kiểm chứng bắt buộc (`tests/Feature/FirebaseGoogleAuthTest.php`):**
  - Kiểm thử config endpoint ở trạng thái tắt/bật và không rò rỉ `FIREBASE_CREDENTIALS`.
  - Kiểm thử mật mã `RS256` thật bằng cặp khóa RSA-2048 tạm thời + chứng thư X.509 tự ký qua `KreaitFirebaseIdTokenVerifier` (hợp lệ, sai chữ ký, hết hạn `exp`, sai `aud`, sai `iss`, sai `sign_in_provider`, `email_verified=false`).
  - Kiểm thử tạo mới khách hàng `individual` (không Admin/HUIT/B2B), Guest Cart Merge, `session()->regenerate()`, chặn open redirect, bảo toàn 2FA, chặn tài khoản khóa / token thu hồi, chặn gộp ngầm email (`409`), liên kết/hủy liên kết tường minh với `current_password`, đồng bộ đăng xuất (`firebase_sign_out` + `X-ElecWeb-Firebase-SignOut: 1`) và xác nhận `id_token` không xuất hiện trong `audit_logs` hay error response.
