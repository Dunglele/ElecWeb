# Báo cáo Xác minh Giai đoạn 3 — Storefront Catalog, Parametric Search, PDP, Brands & Preferences Backend (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ tạo/sửa `app/Http/Controllers/Storefront/`, `app/Services/Catalog/`, `app/Http/Middleware/StorefrontPreferences.php`, `app/Providers/AppServiceProvider.php`, `routes/web.php`, `bootstrap/app.php`, `tests/Feature/StorefrontCatalogTest.php`, `docs/verification/phase-3-backend.md`. Không chỉnh sửa models, migrations, seeders, `resources/`, `lang/`, `config/database.php`, `package.json`, `KE_HOACH_TRIEN_KHAI.md`, hay `README.md`. Không chạy migrate DB chính và không đọc/in bí mật `.env`.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã triển khai

### 1.1. Services (`app/Services/Catalog/`)
- `CatalogUrl.php`: Chuẩn hóa path cho Category (`/c/{parent}`, `/c/{parent}/{child}`), Product (`/p/{brand.slug}/{rawurlencode(mpn)}/{rawurlencode(sku)}`), Brand (`/brands/{slug}`), và helper loại bỏ từng query parameter (`withoutQueryParam`) giữ nguyên các bộ lọc khác + reset `page`.
- `CategoryTreeService.php`: Truy vấn cây danh mục active, gom `descendantIds()` an toàn chống vòng lặp, tính `subtreeProductCounts()` (tổng sản phẩm active gồm cả danh mục con trong 2 query gọn, không N+1), và dựng mảng thuần `headerNavCategories()` (`slug`, `name`, `url`, `children`) tách biệt hoàn toàn khỏi Eloquent Collection `$rootCategories`.
- `PricingFormatter.php`: Ủy quyền trực tiếp về `Product::resolveTierPricing()` và `Product::calculatePriceWithVat()` (bcmath `DECIMAL`, không tách logic giá riêng) để định dạng `price_display` theo chế độ VAT (`excl`/`incl`) và `stock_text` theo `inventoryBalance->available`.
- `SeoMetadataBuilder.php`: Sinh Canonical URL chuẩn hóa, kiểm tra đường dẫn riêng tư (`isPrivatePath` cho `/admin/*`, `/account/*`, `/cart`, `/checkout`, `/login`, `/register`, `/forgot-password`, `/reset-password`, `/verify-email`, `/ui-kit`), và sinh dữ liệu JSON-LD chuẩn không trùng lặp (`Organization` + `WebSite`/`SearchAction`, `BreadcrumbList` + `CollectionPage`, `BreadcrumbList` + `Product`).
- `CatalogQueryService.php`: Bộ lọc & sắp xếp Parametric an toàn (không raw SQL từ input người dùng):
  - Từ khóa `q` (MPN chuẩn hóa `mpn_normalized`, MPN gốc, SKU, tên, mô tả ngắn, tên hãng — escape wildcard `LIKE`).
  - Phạm vi danh mục gồm toàn bộ descendants (`category_id IN descendantIds`).
  - Whitelist hãng theo `brands.slug` active; tồn kho thực `available = on_hand - reserved > 0` (`on_hand > 0` & `whereColumn('on_hand', '>', 'reserved')`); `rohs`; `is_new`/`new`; chuẩn hóa `packaging` (hỗ trợ cả enum DB `cut_tape`/`tape_reel`... và nhãn UI `Cut Tape`/`Tape & Reel`...).
  - Thuộc tính `attrs[code][]` (enum text) và `min[code]`/`max[code]` (numeric chuẩn hóa, hỗ trợ cả dải `value_numeric..value_numeric_max`) xác thực theo whitelist bảng `attributes`.
  - Sắp xếp whitelist: `newest`, `price_asc`, `price_desc`, `mpn`, và thuộc tính số được phép (`{code}`, `{code}_asc`, `{code}_desc` với `is_sortable=true`, subquery ràng buộc bằng `attribute_id` nguyên, đẩy NULL xuống cuối).
  - Phân trang server whitelist `25 / 50 / 100` (`withQueryString()`), eager loading đầy đủ (`brand`, `category.parent`, `inventoryBalance`, `priceTiers`, `documents`, `attributeValues.attribute`), facet counts 1 query nhóm + mảng `$activeFilters` (`label`, `remove_url`).
- `PredictiveSearchService.php`: Tìm kiếm tức thì khớp đúng hợp đồng JSON `docs/verification/phase-2-ui.md` (`parts[{mpn, brand, description, price_display, stock_text, url}]`, `categories[{name, count, url}]`, `brands[{name, url}]`), ưu tiên khớp exact/prefix `mpn_normalized`, hỗ trợ lọc theo danh mục và đồng bộ VAT/locale.

### 1.2. Middleware, Bootstrap, Provider & Controllers
- `app/Http/Middleware/StorefrontPreferences.php`: Đọc `elecweb_locale` (`vi`/`en`) và `elecweb_vat` (`excl`/`incl`) từ cookie/session theo whitelist trước khi render, gọi `App::setLocale()`, share `locale`/`vatMode` cho views, và tự động gắn header `X-Robots-Tag: noindex, nofollow` cho các đường dẫn riêng tư (`SeoMetadataBuilder::isPrivatePath`).
- `bootstrap/app.php`: Miễn mã hóa cookie không nhạy cảm `elecweb_locale`, `elecweb_vat` (`encryptCookies(except: ...)`) để đồng bộ hai chiều với `resources/js/modules/prefs.js`, đăng ký `StorefrontPreferences` vào nhóm `web` và giữ nguyên cấu hình `withExceptions`.
- `app/Providers/AppServiceProvider.php`: Đăng ký View Composer cho `layouts.storefront` cung cấp:
  - `$headerCategories` / `$navCategories` (mảng thuần, không đụng `$rootCategories` Eloquent Collection).
  - `$searchEndpoint = '/api/search/suggest'` và `$prefsEndpoint = '/preferences'`.
  - `$cartCount`: đếm số dòng sản phẩm active (`saved_for_later = false`) từ bảng `carts` / `cart_items` cho user đã đăng nhập hoặc session hiện tại; trả về `0` khi chưa có giỏ (luồng tạo/thêm giỏ vãng lai thuộc GĐ 4).
- Controllers (`app/Http/Controllers/Storefront/`):
  - `HomeController@index` (`GET /`) -> `storefront.home` (`$rootCategories`, `$featuredProducts`, `$brands`, `$seo`, `$canonical`, `$jsonLd`).
  - `CatalogController@search` (`GET /search`) & `CatalogController@category` (`GET /c/{parent}/{child?}`) -> `storefront.catalog` (`$products`, `$category`, `$brands`, `$attributeFilters`, `$activeFilters`, `$seo`, `$canonical`, `$jsonLd`); trả 404 khi danh mục hoặc cặp `parent/child` không hợp lệ; redirect 301 khi truy cập trực tiếp `/c/{child}` về `/c/{parent}/{child}`.
  - `ProductController@show` (`GET /p/{brand}/{mpn}/{sku}`) -> `storefront.product` (`$product` eager đầy đủ, `$pricingSummary`, `$seo`, `$canonical`, `$jsonLd`); xác thực bộ ba canonical `(brand.slug, product.mpn, product.elecweb_sku)` và trả 404 nếu sai lệch; route `mpn` cho phép `.+` kết hợp `rawurldecode` để phục vụ nhất quán các MPN chứa `/` như `LM2596S-5.0/NOPB` và `VL53L0XCXV0DH/1` khi được mã hóa bằng `rawurlencode`.
  - `BrandController@index` (`GET /brands`) -> `storefront.brands` (`$brands` kèm `products_count`) & `BrandController@show` (`GET /brands/{slug}`) -> `storefront.catalog` lọc theo hãng (404 nếu hãng không tồn tại).
  - `SearchSuggestController` (`GET /api/search/suggest`) -> JSON predictive search.
  - `PreferenceController@update` (`POST /preferences`) -> whitelist validation (`locale: vi|en`, `vat_mode: excl|incl`, `currency: VND`), trả 422 với giá trị không hợp lệ (kể cả `GBP`), lưu đồng bộ session + cookie không mã hóa `180 ngày`.
- `routes/web.php`: Đăng ký đầy đủ các route Storefront + route dev/testing-only `/ui-kit` (`app()->environment(['local', 'testing'])`).

---

## 2. Kết quả Kiểm thử & Định dạng Thực tế

Môi trường test cô lập: SQLite `:memory:` theo `phpunit.xml` (không chạm DB chính).

| Kiểm tra | Lệnh thực tế đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Feature Test GĐ 3 | `php artisan test tests/Feature/StorefrontCatalogTest.php --testdox` | **PASS** — `OK (11 tests, 162 assertions)`, `7097ms`. |
| Code Style (Pint) | `./vendor/bin/pint --test app/Http/Controllers/Storefront app/Services/Catalog app/Http/Middleware/StorefrontPreferences.php app/Providers/AppServiceProvider.php routes/web.php bootstrap/app.php tests/Feature/StorefrontCatalogTest.php` | **PASS** (`{"tool":"pint","result":"passed"}`). |

### Các ca kiểm thử đã xác minh trong `StorefrontCatalogTest.php`
1. Trang chủ `/` render thành công với 8 danh mục gốc (có `products_count` tính gộp descendants), sản phẩm nổi bật eager-loaded, 8 hãng, mảng nav header không xung đột và không N+1 (`< 20` queries).
2. Predictive search `GET /api/search/suggest` đúng contract JSON (`parts`, `categories`, `brands`), tìm một phần MPN chuẩn hóa (`stm32-f407`), lọc theo danh mục, đồng bộ giá theo VAT cookie (`165.000 ₫` vs `181.500 ₫`), xử lý rỗng an toàn.
3. Danh mục `/c/{parent}` bao gồm sản phẩm của toàn bộ danh mục con; `/c/{parent}/{child}` lọc đúng con; sai cặp cha-con trả 404; `/c/{child}` redirect 301 về canonical.
4. Lọc kết hợp `>= 3` bộ lọc số (`supply_voltage`, `current_rating`, `operating_temp_max`), thuộc tính text (`mounting_type`), `rohs`, `stock` theo `available = on_hand - reserved`, chuẩn hóa `packaging` (`Cut Tape` và `cut_tape`), `is_new`, kèm chips & `remove_url`.
5. Sắp xếp số học `capacitance` đảm bảo `100 nF < 10 µF` (`capacitance_desc` đảo ngược đúng), cùng `price_asc`, `price_desc`, `mpn`.
6. Phân trang whitelist `25/50/100` kèm `withQueryString()`, fallback `25` khi `page_size` không hợp lệ.
7. An toàn trước bộ lọc rác và payload SQL injection (`sort`, `brand`, `packaging`, `attrs`, `min`, `max`, `q` chứa wildcard/SQL) — trả 200 sạch, không thay đổi dữ liệu và không lộ chip lỗi.
8. PDP `/p/{brand}/{mpn}/{sku}` xác thực bộ ba canonical, xử lý đúng MPN chứa `/` (`LM2596S-5.0/NOPB` -> `%2F`), tải sẵn đầy đủ quan hệ, khớp tier pricing server, trả 404 khi sai brand/MPN/SKU hoặc sản phẩm inactive.
9. `/brands` và `/brands/{slug}` trả 200 đúng dữ liệu, 404 khi hãng không tồn tại.
10. `POST /preferences` và middleware `StorefrontPreferences`: whitelist `vi/en`, `excl/incl`, khóa `GBP` (422), lưu đồng bộ session + cookie không mã hóa, áp dụng vào HTML `<html lang="..." data-vat-mode="...">` trước render, bỏ qua cookie bị sửa trái phép.
11. Route `/ui-kit` trả 200 ở môi trường test kèm `X-Robots-Tag: noindex, nofollow`, xác minh `SeoMetadataBuilder` (private paths + JSON-LD schemas), và xác minh `cartCount` đọc số dòng thật từ `carts`/`cart_items` (`0` khi chưa có giỏ).

---

## 3. Phần chưa xác minh & Ghi chú tích hợp (Integration Blockers / Notes)

1. **JSON-LD script tags trong Blade:** Controllers đã chuẩn bị và truyền sẵn `$seo` & `$jsonLd` (`Organization` + `WebSite`, `BreadcrumbList` + `CollectionPage`, `BreadcrumbList` + `Product`) theo chuẩn `design.md` mục 12.3, nhưng các Blade views `storefront/*.blade.php` thuộc sở hữu phiên UI hiện chưa xuất thẻ `<script type="application/ld+json">` ra HTML; cần phiên UI gắn block render `@foreach($jsonLd ?? [] as $schema)` trong `@push('head')`.
2. **MySQL 8.4 thực tế:** Toàn bộ kiểm thử trong phiên này chạy trên SQLite `:memory:` cô lập theo phân công; kiểm thử trên MySQL 8.4 thực (Docker `127.0.0.1:3307`, concurrency & `CHECK` constraints) do phiên Core / GĐ 1–4 đảm nhiệm.
3. **Guest Cart mutation (GĐ 4):** View Composer đọc `cartCount` thật từ bảng `carts` / `cart_items` theo `user_id` hoặc `session_id`; cho tới khi endpoint `POST /cart/items` (GĐ 4) được triển khai bởi phiên Core, `cartCount` của khách vãng lai tự động là `0`.
4. **URL `%2F` trên reverse proxy thật:** Trong PHP/Laravel test runtime, `/p/{brand}/{mpn}/{sku}` với `rawurlencode` (`LM2596S-5.0%2FNOPB`) hoạt động 200 nhất quán; khi triển khai sau Apache/Nginx thật cần đảm bảo cấu hình `AllowEncodedSlashes NoDecode` (hoặc tương đương) nếu giữ nguyên MPN chứa `/` trong path segment.

---

## 7. Cập nhật Bổ sung sau Supervisor Review (2026-12-01)

1. **Sắp xếp giá (`price_asc` / `price_desc`) theo bậc giá MOQ thực hiển thị:** Thống nhất `CatalogQueryService::applySort()` sắp xếp theo `COALESCE(tier_price_at_moq, base_price)` thay vì chỉ `base_price` (đã có test với `base_price != tier_price`).
2. **Ẩn toàn diện sản phẩm của hãng đã ngừng hoạt động (`brands.is_active = false`):** Bổ sung ràng buộc `whereHas('brand', fn ($b) => $b->where('brands.is_active', true))` trong `CatalogQueryService::baseActiveProductQuery()`, `HomeController`, `CategoryTreeService`, và `PredictiveSearchService`.
3. **Facet Counts chéo (Disjunctive Faceting, không N+1):** Số lượng `(N)` theo từng hãng áp dụng tất cả bộ lọc hiện hành trừ bộ lọc `brand`; số lượng `(N)` theo từng giá trị thuộc tính áp dụng tất cả bộ lọc hiện hành trừ chính thuộc tính `attrs[$code]` đang tính.
4. **Chuẩn hóa đơn vị SI dùng chung (`App\Services\Catalog\EngineeringUnitNormalizer`):** Chia sẻ giữa `CatalogQueryService::parseNumericBounds()` (cho phép lọc `?min[capacitance]=1uF`, `?min[clock_frequency]=72MHz`) và `ProductAdminService` (lưu `value_numeric` chuẩn theo `base_unit`).
5. **Kết quả xác minh mới nhất (SQLite `:memory:`):** `StorefrontCatalogTest` **PASS 14/14 tests** nằm trong lượt tổng hợp `OK (38 tests, 793 assertions, EXIT_CODE=0)` lưu tại `docs/verification/catalog-test-output.txt`; Pint `--test`: **PASS**. Chưa chạy kiểm thử trên MySQL 8.4 thật (thuộc phiên Core) và Browser E2E.
