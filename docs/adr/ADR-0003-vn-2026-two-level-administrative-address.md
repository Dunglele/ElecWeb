# ADR-0003: Địa chỉ Hành chính Việt Nam 2 Cấp 2026 (Tỉnh/TP → Xã/Phường/Đặc khu)

- **Trạng thái:** Accepted (Triển khai Giai đoạn 9 — `P9-08`, `P9-09`, `P9-10`)
- **Ngày chốt:** 2026-12-07
- **Phạm vi:** `vn_address_datasets`, `vn_admin_units`, `addresses`, `vat_profiles`, `orders.shipping_address_snapshot_json`, `orders.vat_profile_snapshot_json`, `/api/vn-addresses/*`, Checkout Step 1–2, Sổ địa chỉ & Hồ sơ VAT

---

## 1. Bối cảnh & Căn cứ Pháp lý (2025–2026)

Từ ngày **01/07/2025**, Việt Nam chính thức vận hành mô hình chính quyền địa phương **2 cấp** theo **Luật Tổ chức chính quyền địa phương số 72/2025/QH15** và **Quyết định số 19/2025/QĐ-TTg** của Thủ tướng Chính phủ về bảng danh mục và mã số các đơn vị hành chính Việt Nam. Mô hình mới bãi bỏ cấp Quận/Huyện trung gian trong cấu trúc địa chỉ hành chính chuẩn, tổ chức thành:

1. **Cấp Tỉnh:** `Tỉnh` / `Thành phố trực thuộc Trung ương` (34 đơn vị).
2. **Cấp Xã:** `Xã` / `Phường` / `Đặc khu` (3.321 đơn vị, bao gồm 13 Đặc khu như `Đặc khu Vân Đồn`, `Đặc khu Cát Hải`, `Đặc khu Phú Quốc`, `Đặc khu Côn Đảo`...).

Trước khi khóa bộ dữ liệu triển khai cho ElecWeb HUIT, nhóm đã rà soát đầy đủ các văn bản sửa đổi, điều chỉnh địa giới hành chính năm 2026 đến mốc:

- `30/2026/QH16`
- `237/NQ-UBTVQH16`
- `36/2026/QH16`
- `39/2026/QH16`
- `388/NQ-UBTVQH16` (**hiệu lực từ 2026-09-20**)

Nếu hệ thống thương mại điện tử tiếp tục bắt buộc trường `Quận / Huyện` (`district`) hoặc phụ thuộc trực tiếp vào API bên ngoài ở runtime checkout sẽ phát sinh 3 rủi ro lớn:
- Khách hàng nhập địa chỉ theo giấy tờ/đơn vị hành chính 2026 không có cấp Quận/Huyện bị chặn đơn.
- Mất khả năng đặt hàng nếu API địa giới bên thứ ba gặp sự cố, giới hạn tốc độ (rate-limit) hoặc thay đổi schema.
- Sai lệch địa chỉ lịch sử trên đơn hàng cũ nếu cập nhật tên/mã đơn vị hành chính mới mà không đóng băng snapshot bất biến.

---

## 2. Nguồn Dữ liệu & Truy xuất Nguồn gốc (Dataset Provenance)

Bộ dữ liệu chuẩn hóa được tải về, kiểm tra tính toàn vẹn bằng SHA-256 và lưu cục bộ trong mã nguồn tại `database/data/vn-admin-units-2026.json` cùng tệp siêu dữ liệu `database/data/vn-provinces-metadata.json`.

| Trường siêu dữ liệu (`vn_address_datasets`) | Giá trị đã khóa |
| :--- | :--- |
| `dataset_version` (`version`) | `v5.2.0` |
| `latest_decree` | `388/NQ-UBTVQH16` |
| `source_url` | `https://github.com/thanglequoc/vietnamese-provinces-database` (commit `8b78ba51`) |
| `effective_date` | `2026-09-20` (gốc pháp lý `2025-07-01`, cập nhật sửa đổi 2026 đến `388/NQ-UBTVQH16`) |
| `retrieved_at` | `2026-12-07T00:00:00Z` |
| `checksum` (SHA-256) | `1ddf7ef51dae6c6f54f06ef8334f6ee28098e8fcb8ce88b3fe874c6ae4a60378` |
| Quy mô đã xác minh | **34** Tỉnh/Thành phố · **3.321** Xã/Phường/Đặc khu (709 Phường, 2.599 Xã, 13 Đặc khu) |

---

## 3. Quyết định Kiến trúc

### 3.1. Lưu trữ Cục bộ & API Nội bộ có Cache (Zero Runtime External Dependency)
- Toàn bộ danh mục Tỉnh/TP và Xã/Phường/Đặc khu được seed idempotent vào MySQL (`vn_address_datasets`, `vn_admin_units`) thông qua `VnAdminUnitSeeder`.
- Storefront và Checkout chỉ gọi **API nội bộ của ứng dụng**:
  - `GET /api/vn-addresses/provinces?q=...`
  - `GET /api/vn-addresses/wards?province_code=...&q=...`
- Tầng `VnAddressService` sử dụng `Cache::remember` theo `dataset_version` và `province_code`, hỗ trợ tìm kiếm không dấu tiếng Việt (`đ`/`Đ` → `d`, chuẩn hóa Unicode về chữ thường ASCII trong cột `search_text`).
- **Tuyệt đối không gọi API bên thứ ba tại thời điểm checkout.**

### 3.2. Bảo toàn Số 0 Đứng đầu (Leading-Zero String Codes) & Vòng đời Dữ liệu
- Mọi mã đơn vị hành chính (`code`, `parent_code`, `province_code`, `ward_code`) dùng kiểu `VARCHAR(16)` — **tuyệt đối không ép kiểu số nguyên (`INT`)**, bảo toàn chính xác các mã có số 0 đứng đầu như `'01'` (Thành phố Hà Nội), `'00004'` (Phường Ba Đình), `'06994'` (Đặc khu Vân Đồn).
- Bảng `vn_admin_units` hỗ trợ cột `parent_code`, `status` (`active` | `inactive`), `effective_from`, `effective_to` và khóa duy nhất `(code, level, dataset_version)` để tiếp nhận các đợt điều chỉnh địa giới tương lai mà không phá vỡ lịch sử.
- Tầng kiểm tra máy chủ (`VnAddressService::resolveValidPair`) bắt buộc xác thực:
  1. Cả `province_code` và `ward_code` đều tồn tại trong phiên bản dataset đang hoạt động (`is_active = true`).
  2. Cả hai đơn vị đều có `status = 'active'`.
  3. `ward.parent_code === province.code` (từ chối cặp lệch Tỉnh/Xã bằng lỗi xác thực HTTP 422 / validation error).

### 3.3. Di chuyển Bổ sung (Additive-Only Migration) & Không Tự động Ánh xạ Mơ hồ
- Migration `2026_12_07_000800_create_vn_admin_units_and_extend_addresses.php` tuân thủ nghiêm ngặt nguyên tắc **chỉ bổ sung (additive-only)**:
  - `addresses`: giữ nguyên toàn bộ bản ghi cũ, chuyển `district` thành `nullable`, thêm `province_code`, `ward_code`, `address_dataset_version`, `address_model` (mặc định `'legacy_3level'` cho dữ liệu cũ; bản ghi mới theo chuẩn 2026 mang `'vn_2level'`).
  - `vat_profiles`: giữ nguyên `registered_address`, bổ sung các cột tùy chọn `province_code`, `ward_code`, `province_name`, `ward_name`, `address_dataset_version`.
- **Không tự động ánh xạ (Zero Ambiguous Auto-Mapping):** Các địa chỉ cũ 3 cấp (`legacy_3level`, có `district` và `province_code = NULL`) được giữ nguyên vẹn khi đọc, hiển thị và chọn lại khi đặt hàng, vì việc suy đoán tự động từ tên Quận/Huyện cũ sang Xã/Phường mới sau sáp nhập 2025–2026 có thể gây giao nhầm địa chỉ.

### 3.4. Đóng băng Snapshot Bất biến trên Đơn hàng (Immutable Order Snapshot)
- Tại thời điểm tạo đơn (`CheckoutService::placeOrder` & `placeOrderFromApprovedRfq`), hệ thống đóng băng đầy đủ vào `orders.shipping_address_snapshot_json` (và `orders.vat_profile_snapshot_json` khi yêu cầu VAT):
  - Nhãn hiển thị (`province`, `ward`, `district` — `null` với 2 cấp, giữ nguyên với 3 cấp cũ)
  - Mã chuẩn (`province_code`, `ward_code`)
  - Phiên bản bộ dữ liệu (`dataset_version`)
  - Mô hình địa chỉ (`address_model`: `'vn_2level'` | `'legacy_3level'`)
- Nếu sau này tên đơn vị hành chính trong `vn_admin_units` đổi hoặc bị đặt `status = 'inactive'`, các đơn hàng đã tạo vẫn giữ nguyên 100% nhãn và mã đã đóng băng tại thời điểm đặt hàng.

---

## 4. Cờ Tính năng & Kế hoạch Hoàn tác (Feature Flag & Rollback Plan)

- Cờ cấu hình: `VN_ADDRESS_TWO_LEVEL_ENABLED` ánh xạ tới `config('commerce.vn_address_two_level_enabled')` (mặc định: `true`).
- **Khi cần tắt khẩn cấp (`VN_ADDRESS_TWO_LEVEL_ENABLED=false`):**
  1. API `/api/vn-addresses/*` trả về `enabled: false, items: []` (HTTP 200) thay vì lỗi 500.
  2. Component `x-vn-address-selector` tự động hạ cấp (graceful degradation) sang nhập tay văn bản (`province`, `ward`, tùy chọn `district`) mà không chặn checkout hay sổ địa chỉ.
  3. Toàn bộ địa chỉ 2 cấp đã lưu, địa chỉ 3 cấp cũ và snapshot trên `orders` vẫn đọc và hiển thị bình thường.
- **Hoàn tác CSDL (`migrate:rollback`):** Migration cung cấp đầy đủ hàm `down()` hoạt động an toàn trên cả SQLite (testing) và MySQL 8.4 (staging/production), gỡ các cột bổ sung trên `addresses`, `vat_profiles` và xóa 2 bảng `vn_admin_units`, `vn_address_datasets`.

---

## 5. Hệ quả & Kiểm chứng

- **Ưu điểm:** Tuân thủ khung hành chính Việt Nam 2026 (2 cấp, bao gồm Đặc khu); tốc độ tìm kiếm mượt không dấu tiếng Việt; loại bỏ rủi ro phụ thuộc API ngoài lúc checkout; bảo toàn tuyệt đối dữ liệu cũ và snapshot đơn hàng.
- **Đánh đổi:** Cần cập nhật tệp JSON cục bộ và chạy lại `VnAdminUnitSeeder` khi có nghị quyết điều chỉnh địa giới mới của UBTVQH, đồng thời giữ trường `district` nullable trên schema trong suốt giai đoạn chuyển tiếp.
