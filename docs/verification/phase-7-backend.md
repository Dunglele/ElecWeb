# Báo cáo Xác minh & Hợp đồng API Giai đoạn 7 — Admin Backoffice Modules (ElecWeb HUIT)

- **Phạm vi sở hữu độc lập:** `app/Http/Middleware/EnsureAdminPermission.php`, `app/Services/Backoffice/`, `app/Http/Controllers/Backoffice/`, `app/Mail/RfqQuotationMail.php`, `routes/backoffice.php`, `tests/Feature/BackofficeModulesTest.php`, `docs/verification/phase-7-backend.md`.
- **Phạm vi loại trừ (do Core worker sở hữu — tuyệt đối không chỉnh sửa):** `/admin/login`, `/admin/orders/*`, `/admin/inventory/*`, `PoCreditService`, `OrderTransitionService`, `InventoryService`, `PdfService`, `app/Models/*`, `database/*`, `composer.json`/`composer.lock`.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hợp đồng Route, Quyền RBAC & Trường Dữ liệu (dành cho UI Worker & Kiểm thử)

Tất cả route dưới tiền tố `/admin/*` đều gắn `X-Robots-Tag: noindex, nofollow`, yêu cầu người dùng đã đăng nhập có vai trò quản trị (`is_active = true`), và kiểm tra quyền qua middleware `admin.permission:<permission>` (`super_admin` luôn được phép). Mọi thao tác ghi đều ghi nhận bản ghi bất biến vào `audit_logs` qua `App\Services\Backoffice\AuditLogger`.

### Module 1 — Dashboard KPI
| Method | Endpoint | Quyền RBAC | View / Contract |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin` | `dashboard.view` | `admin.dashboard`: `$kpis`, `$recentOrders`, `$lowStockItems`. |

### Module 2 — Sản phẩm, Thông số SI, Cross-References, Bulk Status/Price & CSV/XLSX Import/Export
| Method | Endpoint | Quyền RBAC | Payload / Query Contract & Quy tắc nghiệp vụ |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/products` | `products.view` | Query: `q`, `lifecycle_status` (`active\|nrnd\|obsolete\|draft`). View: `admin.products.index` (`$products`). |
| `GET` | `/admin/products/create` | `products.create` | View: `admin.products.form` (`$product=null`, `$categories`, `$brands`, `$attributes`). |
| `POST` | `/admin/products` | `products.create` | Form fields: `mpn`, `elecweb_sku` (unique), `name`, `brand_id`, `category_id`, `lifecycle_status`, `packaging_type`, `moq`, `order_multiple`, `base_price`, `rohs_compliant`, `esd_sensitive`, `is_new`, `tiers[][min_qty, unit_price]`, `attributes[attr_id][value_text, value_numeric?]`, `image`, `datasheet_pdf`, `meta_title`, `meta_description`. Tự chuẩn hóa đơn vị SI qua `EngineeringUnitNormalizer` (`72MHz` -> `72000000`, `100nF` -> `0.0000001`, `10uF` -> `0.00001`); từ chối đơn vị lạ và tràn số bằng validation error `attributes`. |
| `GET` | `/admin/products/{product}/edit` | `products.update` | View: `admin.products.form` (`$product` eager-load `priceTiers`, `attributeValues.attribute`, `documents`, `crossReferences.relatedProduct.brand`). |
| `PUT` | `/admin/products/{product}` | `products.update` | Cùng payload như `POST /admin/products`. |
| `DELETE` | `/admin/products/{product}` | `products.delete` | Xóa mềm (`SoftDeletes`) + ghi `AuditLog`. |
| `POST` | `/admin/products/bulk-status` | `products.update` | `product_ids[]` (min 1), `lifecycle_status` (`active\|nrnd\|obsolete\|draft`). |
| `POST` | `/admin/products/bulk-price` | `products.update` | `product_ids[]` (min 1), `mode` (`percent_increase\|percent_decrease\|fixed_delta\|set_fixed`), `value` (numeric), `apply_to_tiers` (boolean, mặc định `true`). Tính toán chính xác bằng **BCMath DECIMAL**, khóa `FOR UPDATE`, rollback toàn bộ nếu bất kỳ giá nào `< 0`, ghi `AuditLog` (`old`/`new`). |
| `POST` | `/admin/products/{product}/cross-references` | `products.update` | `related_product_id` (nullable, cấm tự tham chiếu chính nó), `relation_type` (`direct_replacement\|functional_equivalent\|accessory\|mating_connector\|upgrade`), `target_brand_name`, `target_mpn`, `compatibility_notes`, `is_verified`. |
| `DELETE` | `/admin/products/{product}/cross-references/{crossReference}` | `products.update` | Kiểm tra `$crossReference->product_id === $product->id` + ghi `AuditLog`. |
| `POST` | `/admin/products/import` | `products.create` + **per-row `products.update` guard** | File `file` (`csv,txt,xlsx <= 5MB`). Cột hỗ trợ: `elecweb_sku`, `mpn`, `name`, `brand_slug`, `category_slug`, `base_price`, `price_tiers` (`min_qty:unit_price;...`), `packaging_type`, `moq`, `order_multiple`, `lifecycle_status`, `rohs_compliant`. **Bảo mật:** Giới hạn ZipArchive/XML chống zip bomb, file mã hóa, XXE (`LIBXML_NONET`), tối đa `500` dòng (từ chối tường minh, không cắt bỏ), báo lỗi theo từng dòng. **RBAC theo dòng:** Nếu SKU đã tồn tại mà tài khoản không có `products.update`, dòng đó bị từ chối ghi đè và báo lỗi cụ thể. |
| `GET` | `/admin/products/export` | `products.export` | Query `format=csv` (mặc định, UTF-8 BOM) hoặc `format=xlsx` (OOXML thật sinh bằng `ZipArchive`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`). Cả 2 định dạng xuất cột `price_tiers` và vô hiệu hóa formula injection. |

### Module 3 — Danh mục (Schema & Cycle Guard), Thuộc tính & Nhà sản xuất
| Method | Endpoint | Quyền RBAC | Payload / Quy tắc an toàn |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/categories` | `categories.view` | View `admin.catalog.index` (`$activeTab='categories'`, `$categories` kèm `attributes` & `products_count`, `$attributes`). |
| `POST` | `/admin/categories` | `categories.create` | `parent_id?`, `code`, `name`, `slug?`, `description?`, `sort_order?`, `is_active?`. |
| `PUT` | `/admin/categories/{category}` | `categories.update` | Cùng fields. **Reparent Cycle Guard:** Chặn chọn chính nó hoặc bất kỳ danh mục con/cháu nào làm `parent_id`; tự tính lại `level` cho toàn bộ cây con. Hỗ trợ `is_active=0` để ẩn an toàn. |
| `POST` | `/admin/categories/{category}/attributes` | `categories.update` | `schema[][attribute_id, is_filterable?, show_in_table?, is_required?, display_order?]` — đồng bộ pivot `category_attributes` + `AuditLog`. |
| `DELETE` | `/admin/categories/{category}` | `categories.delete` | Từ chối xóa cứng nếu có danh mục con hoặc sản phẩm gắn vào (hướng dẫn ẩn `is_active=0`); xóa sạch + gỡ pivot nếu trống. |
| `GET/POST/PUT/DELETE` | `/admin/attributes`, `/admin/attributes/{attribute}` | `attributes.view/create/update/delete` | `code` (`snake_case`), `name`, `unit?`, `base_unit?`, `data_type` (`numeric\|string\|boolean\|range`), `filter_type` (`multi_select\|range\|toggle`), `is_sortable?`, `sort_order?`. Xóa bị chặn nếu đang có giá trị sản phẩm hoặc gắn vào schema danh mục. |
| `GET/POST/PUT/DELETE` | `/admin/brands`, `/admin/brands/{brand}` | `brands.view/create/update/delete` | `code`, `name`, `slug?`, `country?`, `website_url?`, `description?`, `is_featured?`, `is_active?`, `sort_order?`. Xóa bị chặn nếu hãng đang có sản phẩm (hướng dẫn vô hiệu hóa `is_active=0`). |

### Module 6 — Báo giá RFQ (Per-item PDF/Mail) & Đổi trả RMA (State Machine + Work Records)
| Method | Endpoint | Quyền RBAC | Payload / Quy tắc nghiệp vụ |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/quotes` | `quotes.view` | View `admin.quotes.index` (`$quotes` eager-load `user`, `items.product`). |
| `GET` | `/admin/quotes/{rfq}/pdf` | `quotes.view` | Tải tệp PDF báo giá thật (`application/pdf`, `%PDF-`) sinh qua Core `PdfService::render()`. |
| `POST` | `/admin/quotes/{rfq}/quote` | `quotes.approve` | `items[rfq_item_id] => quoted_unit_price` (kiểm tra chặt mọi `rfq_item_id` thuộc đúng `$rfq`; chỉ chấp nhận fallback `quoted_total` khi RFQ đúng 1 dòng), `valid_until` (`>= today`), `admin_notes?`. Khóa RFQ `FOR UPDATE`, tính tổng `quoted_total` bằng BCMath trên server, sinh PDF thật qua Core `PdfService` và gửi email thật kèm tệp PDF qua `Mail::to()->send(new RfqQuotationMail(...))` (theo `MAIL_MAILER=log` mock hoặc SMTP thật). |
| `GET` | `/admin/rma` | `rma.view` | View `admin.rma.index` (`$rmas`). |
| `GET` | `/admin/rma/{rma}/evidence/{index}` | `rma.view` | Tải tệp minh chứng từ private disk `local`. |
| `POST` | `/admin/rma/{rma}/transition` | `rma.update` | `status` (`under_review\|approved_awaiting_return\|item_received\|inspected\|rejected`), `admin_notes?`. Khóa RMA `FOR UPDATE` và kiểm tra chuyển trạng thái từng bước theo `RmaStatus::canTransitionTo()` **TRONG** lock (không nhảy cóc). |
| `POST` | `/admin/rma/{rma}/resolve` | `rma.approve` | `resolution` (`replace\|refund\|reject`), `restock` (boolean), `admin_notes?`. Khóa RMA `FOR UPDATE`: phương án `refund`/`replace` **BẮT BUỘC** RMA đang ở trạng thái `inspected` (đã nhận hàng & kiểm định).<br>- Khi `restock=1`: ủy thác Core `InventoryService::restockFromRmaItem()` (idempotent ledger).<br>- Khi `refund`: tính `refund_amount` bằng BCMath (chặn tối đa `grand_total - refunded_amount`) và tạo bản ghi công việc hoàn tiền `Payment` (`gateway='manual_refund_work_order'`, `status='refund_pending'`, `is_mock=true`, `idempotency_key="rma_refund_work:{$rma->id}"`) chờ kế toán chi trả — **không tuyên bố đã hoàn tiền ngân hàng thực**.<br>- Khi `replace`: ghi snapshot phiếu yêu cầu xuất đổi mới `[WORK_RECORD:REPLACEMENT_FULFILLMENT_WORK_ORDER]` kèm kiểm tra tồn kho trong `admin_notes` & `AuditLog`. |

### Module 7 — Khách hàng, Duyệt HUIT/B2B & Duyệt Hạn mức Công nợ PO (P6-09)
| Method | Endpoint | Quyền RBAC | Payload / Quy tắc nghiệp vụ |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/customers` | `customers.view` | View `admin.customers.index` (`$customers` eager-load `creditAccount` & `orders_count`, `$verifications` với URL tải tài liệu được viết lại sang `/admin/verifications/{id}/document`). |
| `GET` | `/admin/verifications/{verification}/document` | `customers.view` | Tải tài liệu xác minh từ private disk `local`. |
| `POST` | `/admin/verifications/{verification}/approve` | `customers.approve` | Duyệt hồ sơ HUIT/B2B; đối với B2B chỉ tạo sẵn `CreditAccount` mặc định `status='pending'`, `credit_limit='0.00'` (không tự cấp hạn mức). |
| `POST` | `/admin/verifications/{verification}/reject` | `customers.approve` | `reason` (min 3 ký tự). |
| **`PATCH`** | **`/admin/customers/{user}/credit`** | **`customers.update` VÀ `orders.approve_po`** (tái sử dụng quyền sẵn có trong `RbacSeeder`; `super_admin` và `accountant` đạt, `order_cs_staff` chỉ có `customers.update` bị `403`) | Payload: `status` (`pending\|active\|suspended`), `credit_limit` (`numeric >= 0`), `payment_terms_days` (`integer 7..180`, mặc định `30`), `notes?`.<br>**Bất biến nghiệp vụ:** Khóa `users` và `credit_accounts` `FOR UPDATE`; chỉ chấp nhận tài khoản B2B (`b2b_verified_at != null`) hoặc HUIT (`huit_verified_at != null`) khớp điều kiện Core `PoCreditService`; nếu chưa có `CreditAccount` khởi tạo nền `pending / 0.00` trước khi áp dụng duyệt thủ công; từ chối `credit_limit < credit_used` và từ chối `status='active'` khi `credit_limit <= 0`; **tuyệt đối bỏ qua/không cho sửa tay `credit_used` và không tạo biên lai thanh toán giả**; lưu `approved_by`, `approved_at` khi kích hoạt và ghi `AuditLog` (`old`/`new`). |

### Module 8 — Khuyến mãi (Coupons) & Nội dung CMS
| Method | Endpoint | Quyền RBAC | Payload / Quy tắc an toàn |
| :--- | :--- | :--- | :--- |
| `GET/POST/PUT/DELETE` | `/admin/promotions`, `/admin/promotions/{coupon}` | `promotions.view/create/update/delete` | `code`, `name`, `discount_type` (`percent\|fixed`), `discount_value` (`percent <= 100`), `max_discount_amount?`, `eligible_account_type` (`all\|individual\|huit_student\|b2b`), `applicable_category_id?`, `min_order_amount?`, `usage_limit?`, `per_user_limit?`, `starts_at?`, `ends_at?`, `is_active?`. **Safe Delete:** Nếu mã đã có bản ghi `coupon_usages` hoặc `used_count > 0`, `DELETE` chuyển `is_active = false` để bảo toàn lịch sử đơn hàng thay vì xóa cứng. |
| `GET/POST/PUT/DELETE` | `/admin/cms`, `/admin/cms/{cmsContent}` | `cms.view/create/update/delete` | `type` (`hero_banner\|utility_notice\|tech_article\|guide\|faq\|policy`), `title`, `slug`, `summary?`, `body?`, `image_path?` (chỉ `/...` không chứa `..` hoặc `http(s)://`), `link_url?` (chỉ `/...` hoặc `http(s)://`, cấm `javascript:`/`data:`), `status` (`draft\|published\|archived`), `published_at?`, `sort_order?`. Lưu đúng khóa `author_id` theo Model `CmsContent` và tự xóa cache đọc trong request. |

### Hợp đồng Consumer Storefront cho CMS (P7-10) & Runtime Settings (P7-11)

#### 1. Storefront CMS Read Contract (`App\Services\Catalog\CmsReadService` & `GuideController`)
- **Hiển thị công khai:** Chỉ xuất bản ghi `status = 'published'` và `(published_at IS NULL OR published_at <= now())`, sắp theo `sort_order ASC, published_at DESC, id DESC` (1 query/request). Bản ghi `draft`, `archived`, hoặc hẹn giờ tương lai (`published_at > now()`) hoàn toàn ẩn và trả `404` trên tuyến bài viết công khai (chống IDOR draft).
- **Trang chủ (`HomeController@index` -> `storefront.home`):**
  - `$cmsCarouselSlides`: mảng slide `type = 'hero_banner'` (`id`, `slug`, `title`, `summary`, `image`, `image_path`, `link`, `link_url`, `sort_order`) đã qua `sanitizeSafeImagePath` / `sanitizeSafeUrl`. Khi rỗng (`[]`), UI worker giữ fallback 3 slide mặc định phía trên Hero.
  - `$cmsUtilityNotice`: `array{id, slug, title, summary, link, link_url}|null` (cũng được chia sẻ qua `AppServiceProvider` cho `layouts.storefront` & `storefront.*`).
  - `$cmsGuides`: danh sách bài viết/FAQ/chính sách đã xuất bản kèm `url = /guides/{slug}`.
- **Tuyến bài viết kỹ thuật công khai (`routes/web.php`):**
  - `GET /guides` (`storefront.guides.index`) và `GET /guides/{slug}` (`storefront.guides.show`, trả `404` với draft/archived/future).
  - Tự động dùng `view('storefront.guide')` nếu UI worker tạo Blade view, ngược lại trả HTML5 semantic đã escape và lọc nội dung `body` bằng DOM allowlist (`p, br, ul, ol, li, strong, b, em, i, code, pre, h2, h3, h4, blockquote, a[href]` — loại bỏ hoàn toàn `<script>`, `<iframe>`, `<style>`, `<svg>`, thuộc tính `on*`, và URL `javascript:`/`data:`).

#### 2. Shared Runtime Settings Contract (`App\Services\Settings\RuntimeSettings`) — dành cho Core Cart/Checkout & Storefront
- **API công khai:**
  ```php
  $settings = app(\App\Services\Settings\RuntimeSettings::class);
  $settings->value(string $key, mixed $fallback = null): mixed;
  $settings->storeName(): string;
  $settings->hotlineTechnical(): string;
  $settings->defaultVatRate(): string;      // 4dp decimal string, e.g. '0.1000'
  $settings->esdPackagingFee(): string;     // 2dp decimal string, e.g. '15000.00'
  $settings->codMaxOrderAmount(): string;   // 2dp decimal string, e.g. '5000000.00'
  $settings->publicSettings(): array;       // CHỈ 5 khóa whitelist công khai, không bao giờ lộ secret
  $settings->invalidate(): void;            // Tự gọi sau mỗi PUT /admin/settings
  ```
- **5 khóa whitelist duy nhất (`ALLOWED_KEYS`):** `store_name`, `hotline_technical`, `default_vat_rate` (`0..0.5`, scale 4), `esd_packaging_fee` (`0..10000000`, scale 2), `cod_max_order_amount` (`0..1000000000`, scale 2). Mọi khóa ngoài whitelist hoặc `is_public = false` (VD: `reservation_ttl_minutes`, secrets) **luôn trả `$fallback` mà không truy vấn DB**.
- **Thứ tự ưu tiên (Precedence) & Lưu ý Seed Defaults vs `.env` Fallback:**
  1. Giá trị hợp lệ (đúng kiểu & biên) đang lưu trong bảng `system_settings` (`is_public = true`, lazy-cached `elecweb.runtime_settings.v1`, 300s — **chỉ cache các override hợp lệ từ DB**, KHÔNG nhồi sẵn built-in defaults).
  2. Giá trị `$fallback` do caller truyền vào (VD: Core truyền `config('commerce.esd_packaging_fee')` từ `.env` khi DB thiếu khóa, bị sai biên, hoặc bảng chưa tồn tại). **Lưu ý:** Khi `CatalogMetaSeeder` đã seed sẵn 5 dòng vào `system_settings`, các dòng hợp lệ trong DB sẽ đóng vai trò DB override và ưu tiên hơn `.env` fallback cho tới khi Admin cập nhật hoặc xóa dòng đó; built-in defaults của `RuntimeSettings` chỉ dùng khi cả DB override lẫn `$fallback` đều vắng/null.
  3. **Core Cart/Checkout consumers (P7-11):** Core có thể đọc trực tiếp:
     - `app(RuntimeSettings::class)->value('esd_packaging_fee', config('commerce.esd_packaging_fee', '15000.00'))`
     - `app(RuntimeSettings::class)->value('cod_max_order_amount', config('commerce.cod_max_order_amount', '5000000.00'))`
     - `app(RuntimeSettings::class)->value('default_vat_rate', config('commerce.default_vat_rate', '0.1000'))` (chỉ làm mặc định khi sản phẩm không khai báo `vat_rate` riêng).
- **View Sharing (`AppServiceProvider`):** Tự động chia sẻ `$storeName`, `$hotlineTechnical`, `$runtimeSettings`, và `$cmsUtilityNotice` cho cả `layouts.storefront` và `storefront.*`.

### Module 9 — Phân quyền RBAC, Gán vai trò Nhân sự, Cấu hình & Audit Logs
| Method | Endpoint | Quyền RBAC | Payload / Quy tắc bảo mật |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/roles` | `roles.view` | View `admin.system.index` (`$activeTab='roles'`, `$roles` kèm `permissions`/`users_count`, `$permissions`, `$permissionMatrix` nhóm theo module, `$staffUsers`). |
| `POST` | `/admin/roles` | `roles.create` | `name` (`snake_case`, unique), `display_name`, `description?`, `permission_ids[]?` (tạo vai trò tùy chỉnh `is_system=false`). |
| `PUT` | `/admin/roles/{role}/permissions` | `roles.update` | `permission_ids[]`. Chặn sửa quyền của vai trò hệ thống `super_admin`. |
| `DELETE` | `/admin/roles/{role}` | `roles.delete` | Chặn xóa vai trò hệ thống (`is_system=true`) hoặc vai trò đang gán cho nhân sự. |
| `PUT` | `/admin/staff/{user}/roles` | `roles.update` + **bắt buộc `super_admin`** | `role_ids[]` (present array), `is_active?` (boolean). **Last Super Admin Guard:** Khóa `FOR UPDATE`, cấm gỡ vai trò `super_admin` hoặc khóa (`is_active=0`) tài khoản `super_admin` hoạt động cuối cùng của hệ thống. Ghi `assigned_by` trên `user_has_roles` và `AuditLog`. |
| `GET/PUT` | `/admin/settings` | `settings.view` / `settings.update` | `store_name`, `default_vat_rate`, `esd_packaging_fee`, `cod_max_order_amount`, `hotline_technical`. |
| `GET` | `/admin/audit-logs` | `audit_logs.view` | Danh sách `AuditLog` phân trang 25 bản ghi (chỉ đọc, bất biến). |

---

## 2. Đối chiếu các lỗi Review đã khắc phục & Bằng chứng Kiểm thử

| Hạng mục Review | Giải pháp triển khai | Test hồi quy xác minh (`catalog-test-output.txt`) |
| :--- | :--- | :--- |
| Import SKU vượt quyền `products.update` | Kiểm tra quyền **theo từng dòng** (`$actor->hasPermission('products.update')` với SKU đã tồn tại, `products.create` với SKU mới) trong `ProductAdminService::importSpreadsheet()`. | `BackofficeModulesTest::test_import_enforces_per_row_update_permission_and_si_unit_normalization` |
| Chuẩn hóa đơn vị SI cho thuộc tính số (`72MHz` -> `72`) | Dùng chung `App\Services\Catalog\EngineeringUnitNormalizer` (BCMath) cho cả `ProductAdminService` và `CatalogQueryService`; từ chối đơn vị không hợp lệ & tràn số. | `BackofficeModulesTest::test_import_enforces_per_row_update_permission_and_si_unit_normalization` (`72MHz -> 72000000`, `100nF < 10uF`, `?min[capacitance]=1uF`, chặn `72Widgets` & `999999999999999GHz`) |
| Bulk Price, Cross-Refs, CSV+XLSX & bảo mật Zip/XML | `ProductAdminService::bulkUpdatePrices()` (BCMath + `lockForUpdate()` + rollback âm), `addCrossReference()`/`deleteCrossReference()` (cấm tự tham chiếu), `ProductSpreadsheetCodec` (chống zip bomb, mã hóa, XXE, `>500` dòng, xuất XLSX OOXML + `price_tiers`). | `BackofficeModulesTest::test_product_crud_bulk_price_bcmath_cross_references_and_csv_xlsx_import_export` |
| Taxonomy CRUD, Schema, Reparent Cycle & Safe Delete | `CatalogTaxonomyAdminService` chặn vòng lặp phân cấp cha-con/cháu, tính lại `level` cây con, đồng bộ `category_attributes`, chặn xóa cứng danh mục/thuộc tính/hãng còn liên kết, vô hiệu hóa coupon đã có `coupon_usages`. | `BackofficeModulesTest::test_taxonomy_update_reparent_cycle_schema_sync_safe_delete_and_promo_cms_crud` |
| RBAC Roles CRUD, gán nhân sự & Last Super Admin Guard | `RbacAdminService` hỗ trợ tạo/sửa quyền/xóa role tùy chỉnh, `PUT /admin/staff/{user}/roles` (Super Admin only) khóa `FOR UPDATE` cấm gỡ quyền/vô hiệu hóa `super_admin` hoạt động cuối cùng. | `BackofficeModulesTest::test_rbac_roles_crud_staff_assignment_and_last_super_admin_guard` + `test_rbac_blocks_guests_non_admins_and_unauthorized_admin_writes` |
| P7-07 RFQ per-item PDF/Mail & RMA state machine + work records | `RfqRmaAdminService::quoteRfq()` nhận `items[rfq_item_id]` kiểm tra chủ sở hữu dòng, cộng tổng BCMath server, xuất PDF qua Core `PdfService` & gửi `RfqQuotationMail`; `transitionRma()` bắt buộc chuyển từng bước trong lock; `resolveRma()` yêu cầu `inspected` và tạo bản ghi công việc `Payment(refund_pending, is_mock=true)` hoặc snapshot work order đổi mới rõ nhãn. | `BackofficeModulesTest::test_rfq_per_item_pdf_mail_rma_explicit_transitions_work_records_and_b2b_verification` |
| P6-09 Duyệt hạn mức PO `PATCH /admin/customers/{user}/credit` | Middleware kép `customers.update` + `orders.approve_po` (`super_admin` và `accountant` đạt, `order_cs_staff` bị `403`); khóa `FOR UPDATE`; chỉ tài khoản B2B/HUIT đã xác minh; `credit_limit >= credit_used`; cấm sửa tay `credit_used`; ghi `approved_by`/`approved_at`/`AuditLog`. | `BackofficeModulesTest::test_po_credit_limit_management_guards_rbac_verified_accounts_credit_used_and_audit` |
| P7-10 Storefront CMS Consumers, `author_id` & XSS/URL Sanitizer | Tạo `CmsReadService` (1 query/request, chỉ lấy `published` & `published_at <= now()`), truyền `$cmsCarouselSlides`/`$cmsUtilityNotice`/`$cmsGuides` vào Trang chủ & Layout, thêm tuyến `/guides` & `/guides/{slug}` (DOM allowlist sanitizer, chặn draft/future `404`), sửa `created_by` -> `author_id` và validate `image_path`/`link_url` ở Admin CMS. | `BackofficeModulesTest::test_cms_storefront_consumers_visibility_draft_future_guard_url_validation_and_xss_sanitization` |
| P7-11 Shared `RuntimeSettings` (Whitelist, Lazy Cache, Invalidation & Caller Fallback) | Tạo `App\Services\Settings\RuntimeSettings` chỉ cache các DB override hợp lệ trong 5 khóa whitelist (đảm bảo `value($key, $fallback)` trả `$fallback` của caller khi DB thiếu/sai biên/bảng chưa có, còn DB hợp lệ thắng fallback), tự `invalidate()` sau `PUT /admin/settings`, view share `$storeName`/`$hotlineTechnical`/`$runtimeSettings`, không lộ khóa ẩn/secret. | `BackofficeModulesTest::test_runtime_settings_cache_invalidation_bounds_view_sharing_and_no_secret_disclosure` |

---

## 3. Kết quả Kiểm thử & Định dạng Thực tế (Sẵn sàng bàn giao Core chạy MySQL GĐ 8)

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Lượt trước (Historical baseline) | 4 Suite cô lập SQLite `:memory:` (trước P7-10/P7-11) | **PASS** — `OK (38 tests, 793 assertions)`, `29.951s`, `EXIT_CODE=0`. |
| **Lượt mới nhất (bao gồm P7-10 CMS & P7-11 RuntimeSettings)** | `php artisan test tests/Feature/StorefrontCatalogTest.php tests/Feature/ToolsAndBomTest.php tests/Feature/AccountPortalTest.php tests/Feature/BackofficeModulesTest.php --testdox` (nguyên văn tại `docs/verification/catalog-test-output.txt`) | **PASS** — **`OK (40 tests, 868 assertions)`**, `44.194s`, **`EXIT_CODE=0`** (`StorefrontCatalogTest`: 14, `ToolsAndBomTest`: 9, `AccountPortalTest`: 8, `BackofficeModulesTest`: 9). |
| Code Style (Pint) | `./vendor/bin/pint` trên toàn bộ tệp sở hữu mới/cập nhật | **PASS** (`{"tool":"pint","result":"passed"}`, `EXIT_CODE=0`). |

**Handoff GĐ 8 cho Core worker (Docker MySQL `mysql_testing`):** Toàn bộ mã nguồn & 4 tệp kiểm thử (`StorefrontCatalogTest.php`, `ToolsAndBomTest.php`, `AccountPortalTest.php`, `BackofficeModulesTest.php` — tổng **40 tests, 868 assertions**) đã đóng băng sẵn sàng để Core chạy kiểm thử hồi quy tổng hợp trên MySQL 8.4 cô lập (phiên này không chạy MySQL song song với Core).

---

## 4. Giới hạn & Hạng mục chưa xác minh (Báo cáo trung thực)
1. **UI Forms nối các endpoint GĐ 7 mới:** Các Blade view hiện có của UI worker chưa có form đầy đủ cho toàn bộ các endpoint mới (`bulk-price`, `cross-references`, `categories/{id}` update/schema/delete, `brands`/`attributes`/`promotions`/`cms` update/delete, `roles` create/delete & `staff/{user}/roles`, `rma/{id}/transition`, `quotes/{id}` per-item & `/pdf`, `PATCH /admin/customers/{user}/credit`); UI worker sẽ nối form theo hợp đồng ở Mục 1.
2. **Hoàn tiền / Đổi mới RMA & Gửi Email:** Hoàn tiền RMA tạo phiếu công việc `Payment(status=refund_pending, is_mock=true)` chờ kế toán chi trả và đổi mới RMA tạo snapshot work order chờ kho xuất — không kết nối cổng ngân hàng thực. Email báo giá RFQ gửi qua Laravel Mailer (`MAIL_MAILER=log` cục bộ hoặc SMTP khi cấu hình).
3. **MySQL 8.4 & Browser E2E:** Chưa chạy test trên MySQL 8.4 thực (Core worker sở hữu MySQL test/Docker) và chưa chạy Browser QA trên 6 viewport.
