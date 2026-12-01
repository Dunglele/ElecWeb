# Báo cáo Xác minh Giai đoạn 5 — Compare, BOM Tool, Engineering Tools, Track Order & Support UI (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ chỉnh sửa/tạo mới trong `resources/`, `docs/verification/phase-5-ui.md` (và `public/build/` từ `npm run build`). Không đụng backend/routes/models/tests/plan.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã xây dựng

- `resources/views/storefront/compare.blade.php`: So sánh 2–5 mã linh kiện song song (`$products`), công tắc client-side *"Chỉ hiện thông số khác biệt"*, giữ nút Mua (`POST /cart/items`) & Datasheet PDF ở đầu mỗi cột, chỉ cuộn ngang bên trong `.ew-table-wrap`.
- `resources/views/storefront/bom.blade.php`: Nhập BOM qua tải tệp CSV/XLSX hoặc dán danh sách (`POST /bom/import` kèm ánh xạ cột `col_mpn`, `col_qty`, `col_designator`), bảng đối khớp hiển thị trạng thái (*Khớp kho / Tồn không đủ / Hết hàng + gợi ý thay thế*), hệ số nhân mạch `× N board` (`POST /bom/recalculate`), lưu dự án (`POST /bom/save`), đẩy dòng hợp lệ vào giỏ (`POST /bom/add-to-cart`), xuất `GET /bom/{id}/export?format=csv|pdf`, và sao chép link chia sẻ chỉ đọc (`$shareUrl`, hỗ trợ chế độ `$isReadOnly`).
- `resources/views/storefront/tools.blade.php` + `resources/js/modules/tools.js`: 4 công cụ tính toán client-side tức thì (vòng màu điện trở 4/5 vạch, điện trở hạn dòng LED, cầu phân áp, quy đổi tụ điện `pF`/`nF`/`µF`) kèm nút dẫn trực tiếp tới `/search?q=...`.
- `resources/views/storefront/track-order.blade.php`: Form tra cứu khách vãng lai `GET /track-order?order_code=&contact=` hiển thị tiến trình 5 bước và tóm tắt đơn hàng (không lộ thông tin nhạy cảm).
- `resources/views/storefront/support.blade.php`: 4 nhóm FAQ Accordion (*Đặt hàng & BOM*, *VAT & B2B*, *ESD & RMA*, *Sinh viên HUIT*) và form gửi yêu cầu kỹ thuật `POST /support` (`name`, `email`, `mpn`, `topic`, `message`).

---

## 2. Hợp đồng Tích hợp (Backend Contract GĐ 5)

| View | Biến Controller | Endpoints / Form Fields |
| :--- | :--- | :--- |
| `storefront.compare` | `$products` (Collection 2..5 `Product` eager `brand`, `priceTiers`, `inventoryBalance`, `documents`, `attributeValues.attribute`) | `GET /compare?ids[]=...`, `POST /cart/items` |
| `storefront.bom` | `$bom` (`?Bom`), `$items` (Collection `BomItem` + `matchedProduct`, `suggestedProduct`), `$summary` (`matched`, `insufficient`, `unmatched`), `$shareUrl` (`?string`), `$isReadOnly` (bool) | `POST /bom/import` (`bom_file`, `raw_lines`, `col_mpn`, `col_qty`, `col_designator`), `POST /bom/recalculate` (`bom_id`, `board_multiplier`), `POST /bom/save` (`bom_id`, `name`, `board_multiplier`), `POST /bom/add-to-cart` (`bom_id`, `board_multiplier`), `GET /bom/{id}/export?format=csv\|pdf` |
| `storefront.tools` | Không bắt buộc (thuần client-side) | `GET /tools` -> link tới `/search?q=...` |
| `storefront.track-order` | `$order` (`?Order`), `$notFound` (bool) | `GET /track-order?order_code=&contact=` |
| `storefront.support` | Không bắt buộc (dùng `session('status')` & `$errors`) | `POST /support` (`name`, `email`, `mpn`, `topic`, `message`) |

---

## 3. Kiểm tra đã chạy & Giới hạn
- `npm run build`: **PASS** (517ms) — `app-DcIjmip4.css` (72.16 kB / gzip 15.91 kB), `app-DiLxEftv.js` (31.87 kB / gzip 9.53 kB).
- Kiểm tra tĩnh: 0 lời gọi named `route()` chưa tồn tại, 0 lệnh gán `innerHTML`.
- **Chưa xác minh:** Chưa chạy Browser QA thực tế trên 6 viewport và chưa chạy PHP/Laravel runtime.
