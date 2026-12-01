# Báo cáo Xác minh Giai đoạn 3 — Storefront Catalog, Parametric Search, PDP & Brands UI (ElecWeb HUIT)

- **Phạm vi thực thi độc lập:** Chỉ chỉnh sửa/tạo mới trong `resources/`, `lang/`, `public/images/`, `docs/verification/phase-3-ui.md` (và build output `public/build/` từ `npm run build`). Không đụng `app/`, `routes/`, `config/`, `database/`, `tests/`, `package.json`, `vite.config.js`, `KE_HOACH_TRIEN_KHAI.md`, `README.md`, hoặc `FrontEnd/`.
- **Ngày ghi nhận:** 2026-12-01

---

## 1. Hạng mục đã xây dựng

### 1.1. Storefront Views (`resources/views/storefront/`)
- `resources/views/storefront/home.blade.php`: Trang chủ kỹ thuật gọn (Hero 70/30 kèm thao tác nhanh, không quảng cáo chứng nhận/đối tác bịa), lưới 8 danh mục gốc (4 cột desktop / 2 cột mobile) kèm danh mục con `/c/{parent.slug}/{child.slug}`, lưới sản phẩm nổi bật/mới, dải nhà sản xuất và khối công cụ kỹ thuật.
- `resources/views/storefront/catalog.blade.php`: Trang Danh mục & Tìm kiếm tham số (Parametric Search) với form GET đầy đủ (`q`, `brand`, `category`, `stock`, `rohs`, `packaging`, `attrs[code][]`, `min[code]`, `max[code]`, `sort`, `page_size`), ma trận lọc Desktop có ô lọc nhanh từng hộp, Mobile Slide-over Filter Drawer hoạt động thật, Active Filter Chips xóa từng tiêu chí, bảng Desktop sticky cột MPN + form mua trực tiếp, Mobile Compact Engineering Cards (`< 768px`), phân trang `25/50/100` và thanh nổi Compare (`GET /compare?ids[]=...`, chọn `2..5` mã).
- `resources/views/storefront/product.blade.php`: Trang Chi tiết Sản phẩm (PDP) bố cục 65/35 Sticky Buy Box trên Desktop (Buy Box đặt ngay dưới thông tin định danh trên Mobile/Tablet), ảnh sản phẩm (`image_path` hoặc fallback SVG minh họa) + tab sơ đồ chân (`pinout_image_path` nếu có), Copy 1-click MPN/SKU, danh sách Datasheet/CAD chỉ render link có thật trong DB (thiếu thì báo chưa có), bảng thông số kỹ thuật Key-Value click để lọc linh kiện tương đương, và bảng Cross-Reference.
- `resources/views/storefront/brands.blade.php`: Danh mục Nhà sản xuất A–Z có thanh nhảy chữ cái, nhóm theo chữ cái đầu, số SKU (nếu có `products_count`) và link lọc `/search?brand={brand.slug}`.

### 1.2. Cập nhật Components, Layout & JS
- `resources/views/layouts/storefront.blade.php`: Header đọc `$navCategories` (hoặc `$headerCategories`) dạng mảng riêng biệt, **không xung đột** với `$rootCategories` (Eloquent Collection) của `storefront/home.blade.php`; đồng bộ fallback slugs khớp với `CatalogSeeder.php`.
- `resources/views/components/compact-product-card.blade.php` & `resources/views/components/pdp-buy-box.blade.php`: Nhận đầy đủ props `productId`, `actionUrl` (mặc định `/cart/items`), `moq`, `multiple`, `vatRate`, `esdSensitive`, `leadTimeDays`; dùng `<form method="POST" action="/cart/items" data-submit-lock>` thật kèm `@csrf`, `product_id`, `quantity`, `customer_reference` (không dùng nút mua inert). Các nút BOM/RFQ/Watchlist chưa có backend GĐ 5–6 được `disabled` kèm giải thích rõ, không có toast giả thành công. Sinh ID duy nhất cho từng instance Buy Box để tránh trùng ID trên DOM.
- `resources/js/modules/catalog.js` (nạp qua `resources/js/app.js`): Xử lý Compare Tray (`2..5` mã -> `GET /compare?ids[]=...`), lọc nhanh trong hộp Parametric (`[data-filter-search]`), auto-submit cho `sort`/`page_size`, và chuyển tab ảnh/pinout trên PDP; có cleanup qua `AbortController`.
- `public/images/component-placeholder.svg`: Ảnh vector minh họa linh kiện chung (ghi rõ "Hình minh họa linh kiện") dùng khi `$product->image_path` rỗng.

---

## 2. Hợp đồng Tích hợp (Backend / Controller Contract)

### 2.1. Biến Controller truyền cho từng View

| View | Biến bắt buộc / tùy chọn | Quan hệ Eloquent khuyến nghị eager-load |
| :--- | :--- | :--- |
| `storefront.home` | `$rootCategories` (Collection `Category`), `$featuredProducts` (Collection `Product`), `$brands` (Collection `Brand`), tùy chọn `$navCategories` (array cho Header) | `$rootCategories`: `children` + `withCount('products')`; `$featuredProducts`: `brand`, `inventoryBalance`, `priceTiers`, `documents` |
| `storefront.catalog` | `$products` (LengthAwarePaginator), `$category` (`?Category`), `$brands` (Collection `Brand`), `$attributeFilters` (array/Collection), `$activeFilters` (array tùy chọn `[['label' => ..., 'remove_url' => ...]]`) | `$category`: `parent`, `children`; `$products`: `brand`, `inventoryBalance`, `priceTiers`, `documents`, `attributeValues.attribute` |
| `storefront.product` | `$product` (`Product`) | `brand`, `category.parent`, `priceTiers`, `attributeValues.attribute`, `inventoryBalance`, `documents`, `crossReferences.relatedProduct.brand` |
| `storefront.brands` | `$brands` (Collection `Brand`) | `withCount('products')` (tùy chọn) |

### 2.2. Cấu trúc `$attributeFilters` cho `storefront.catalog`
Mỗi phần tử (array hoặc object) gồm:
```php
[
    'code' => 'supply_voltage',          // string (khớp attributes.code)
    'name' => 'Điện áp định mức',        // string
    'unit' => 'V',                       // ?string
    'filter_type' => 'range',            // 'multi_select' | 'range'
    'is_sortable' => true,               // bool (được đưa vào select sort nếu backend whitelist)
    'options' => [                       // dùng khi filter_type === 'multi_select'
        ['value' => 'LQFP-48', 'label' => 'LQFP-48', 'count' => 12],
    ],
]
```

### 2.3. Hợp đồng Query / Form / Canonical URL
- **Catalog GET Form** (`action`: `/c/{parent.slug}/{category.slug}`, `/c/{category.slug}`, hoặc `/search`):
  - `q` (string), `brand` (brand slug), `category` (category slug), `stock` (`1`), `rohs` (`1`), `packaging` (string)
  - `attrs[{code}][]` (array of strings), `min[{code}]` (numeric), `max[{code}]` (numeric)
  - `sort`: `newest` | `price_asc` | `price_desc` | `mpn` | `{attribute.code}` (backend whitelist)
  - `page_size`: `25` | `50` | `100`
- **Compare GET Form:** `GET /compare?ids[]=...` (2..5 `product.id`).
- **Add to Cart POST Form:** `POST /cart/items` với `@csrf`, `product_id`, `quantity` (`min=moq`, `step=order_multiple`), `customer_reference` (string, nullable).
- **Canonical URLs (mọi path segment đều `rawurlencode`):**
  - Category: `/c/{parent.slug}/{category.slug}` (hoặc `/c/{category.slug}` cho danh mục gốc)
  - Product: `/p/{brand.slug}/{product.mpn}/{product.elecweb_sku}`
- **Header Nav Isolation:** Nếu backend chia sẻ danh mục điều hướng cho Header qua View Composer, dùng biến `$navCategories` (mảng `[['slug','name','url','children' => [['name','url']]]]`) để không bao giờ xung đột với `$rootCategories`.

---

## 3. Kiểm tra đã chạy & Kết quả thực tế

| Kiểm tra | Lệnh đã chạy | Kết quả thực tế |
| :--- | :--- | :--- |
| Production build Vite + Tailwind 4 (sau vá SEO + malformed query) | `npm run build` | **PASS** (exit 0). |
| Kiểm tra xuất JSON-LD an toàn | `grep -rn "application/ld+json" resources/views/` | **PASS**: `resources/views/layouts/base.blade.php` render `@foreach ($jsonLdBlocks as $ldJson)` với `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` và khử trùng lặp theo fingerprint. |
| Kiểm tra không cast raw `(string) request()->query(...)` | `grep -rn "(string) request()->query" resources/views/` | **PASS**: 0 kết quả; toàn bộ query đọc qua `is_scalar` / whitelist để tránh lỗi 500 Array-to-string khi query malformed. |

### Bản vá Review SEO, Supervisor Audit & 5 Lỗi UI Review (đã áp dụng ở UI layer)
1. **SEO & JSON-LD (`layouts/base.blade.php`, `layouts/storefront.blade.php`, `storefront/{home,catalog,product,brands}.blade.php`)**: Ưu tiên `$seo['title']`, `$seo['description']`, `$seo['canonical']`/`$canonical`, `$seo['robots']`/`$seo['noindex']` và `$jsonLd` từ controller; xuất `<script type="application/ld+json">` với `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` và khử trùng lặp; không ghi đè canonical `/brands/{slug}`.
2. **Malformed query safety (`storefront/catalog.blade.php` & các view lọc)**: Dùng `is_scalar` / whitelist `sort` & `page_size` và chuẩn hóa nested-array-safe cho `attrs[code][]`, `min[code]`, `max[code]`.
3. **MOQ / Order Multiple step (`pdp-buy-box`, `compact-product-card`, `storefront/catalog`, `storefront/cart`)**: Tính `min` và `value` mặc định bằng `ceil($moq / $multiple) * $multiple`, giữ nguyên nhãn hiển thị `MOQ` gốc.
4. **Button dynamic disabled state (`components/button.blade.php`)**: Tách class `<button>` dùng `disabled:opacity-50 disabled:cursor-not-allowed disabled:pointer-events-none` (không gắn tĩnh `pointer-events-none` lên `<button>` để nút Compare kích hoạt bằng JS `disabled = false` click được ngay).
5. **Initial Tier Pricing (`pdp-buy-box.blade.php` & `resources/js/modules/ui-controls.js`)**: Sắp xếp tier theo `min` tăng dần, chọn bậc cao nhất thỏa `min <= defaultQty` (không mặc định `index 0`), và chạy `syncBuyBoxTier()` ngay khi `initUiControls()` khởi tạo (cũng như khi `input` hoặc đổi VAT).
6. **Pagination `page_size` (`components/pagination.blade.php`)**: Đổi sang `name="page_size"` nằm trong form GET `data-auto-submit`, giữ nguyên toàn bộ tham số filter/sort hiện hành và tự bỏ `page` để reset về trang 1.
7. **PDP Image/Pinout Tabs A11y (`storefront/product.blade.php` & `resources/js/modules/catalog.js`)**: Bổ sung `id`/`aria-controls`/`role="tabpanel"`/`aria-labelledby`, roving `tabindex` (`0`/`-1`), điều hướng bàn phím `ArrowLeft`/`ArrowRight`/`Home`/`End` và đồng bộ `aria-selected` + `hidden`.
8. **Touch target 44px mobile**: Nâng chiều cao tối thiểu `44px` trên mobile (`h-[44px] md:h-[36px]` / `min-h-[44px]`) cho `components/input`, `components/select`, `components/pagination`, filter toolbar/drawer `catalog.blade.php`, quantity inputs `pdp-buy-box`/`cart`, và tab lọc `account/orders/index.blade.php`.
- **Build sau bản vá 5 lỗi:** `npm run build` **PASS** (248ms) — `app-BS-_KI73.css` (72.79 kB / gzip 16.02 kB), `app-CEvARbE-.js` (32.67 kB / gzip 9.75 kB). **Chưa chạy Browser QA thực tế / PHP runtime.**

---

## 4. Phần CHƯA xác minh (Giới hạn phiên UI độc lập)

1. **Chưa chạy Browser QA thực tế:** Chưa kiểm thử render/tương tác trực tiếp trên trình duyệt thật qua 6 viewport (`360`, `390`, `768`, `1024`, `1280`, `1440`px), chưa xác minh trực quan sticky MPN, Filter Drawer, Compare Tray, PDP Buy Box và touch target `44px` trên trình duyệt.
2. **Chưa chạy PHP / Laravel runtime & Controller integration:** Chưa biên dịch Blade bằng PHP và chưa kiểm thử với dữ liệu thật từ MySQL/Controller (do không chạy `php`/server/test trong phiên UI độc lập).
3. **Chưa đo Lighthouse / Accessibility tự động / JSON-LD runtime.**
