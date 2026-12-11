<div align="center">

<img src="public/images/elecweb-huit-logo.svg" alt="ElecWeb HUIT Logo" width="260" />

# ⚡ ElecWeb HUIT — Electronic Components & Embedded B2B/HUIT E-Commerce Platform

**Nền tảng thương mại điện tử linh kiện điện tử, bán dẫn, vi điều khiển, thiết bị nhúng & giải pháp B2B/Lab phòng thí nghiệm HUIT — kiến trúc Cloud-Native trên Laravel 13, MongoDB Atlas, Cloudinary CDN, Vercel Serverless & n8n AI Chatbot.**

[![Laravel 13](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.3%20%E2%80%93%208.5-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![MongoDB Atlas](https://img.shields.io/badge/MongoDB-Atlas%20Cloud-47A248?style=for-the-badge&logo=mongodb&logoColor=white)](https://www.mongodb.com/atlas)
[![Cloudinary](https://img.shields.io/badge/Cloudinary-CDN%20Media-3448C5?style=for-the-badge&logo=cloudinary&logoColor=white)](https://cloudinary.com)
[![Vercel](https://img.shields.io/badge/Deploy-Vercel%20Serverless-000000?style=for-the-badge&logo=vercel&logoColor=white)](https://vercel.com)
[![Tailwind CSS 4](https://img.shields.io/badge/Tailwind%20CSS-4.x-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![n8n AI](https://img.shields.io/badge/n8n-AI%20Webhook%20Bot-EA4B71?style=for-the-badge&logo=n8n&logoColor=white)](https://n8n.io)

</div>

---

## ✨ Tính năng nổi bật

### 🛒 1. Storefront Kỹ thuật chuẩn Kỹ sư Điện tử
- **Tìm kiếm thông minh (Predictive Omnibox Search)**: Gợi ý thời gian thực theo mã linh kiện (`MPN` chuẩn hóa), `ElecWeb SKU`, tên sản phẩm, danh mục và hãng sản xuất (`GET /api/search/suggest`).
- **Lọc tham số kỹ thuật (Parametric Search & Disjunctive Facets)**: Lọc đa chiều theo điện áp, dòng điện, điện trở, điện dung, nhiệt độ hoạt động, kiểu chân, chuẩn RoHS, đóng gói (`Cut Tape`, `Tape & Reel`, `Tray`, `Tube`), còn hàng sẵn kho và sắp xếp theo bậc giá MOQ.
- **Trang chi tiết linh kiện (PDP)**: Hiển thị bảng **giá theo bậc số lượng (Volume Price Tiers)**, chuyển đổi **Giá chưa VAT / Đã gồm VAT** toàn cục (`VI / EN`), ảnh PNG tách nền trên Cloudinary CDN, tài liệu kỹ thuật/Datasheet, **linh kiện thay thế tương đương (Cross-Reference)** và **sản phẩm liên quan** ưu tiên hàng sẵn kho.
- **Bộ công cụ Kỹ sư**:
  - 📋 **BOM Tool (`/bom`)**: Nhập/tải lên danh sách linh kiện BOM, tự khớp SKU & nhân hệ số bo mạch, đẩy hàng loạt vào giỏ hàng.
  - ⚖️ **So sánh linh kiện (`/compare`)**: So sánh thông số kỹ thuật cạnh nhau.
  - 🧮 **Công cụ tính toán điện tử (`/tools`)** & **Tra cứu đơn hàng khách vãng lai (`/track-order`)**.

### 💳 2. Thương mại điện tử, Kho hàng & B2B / HUIT
- **Checkout 3 bước & Idempotency**: Chống tạo trùng đơn hàng qua `idempotency_keys`, hỗ trợ **đóng gói chống tĩnh điện (ESD Safe)**, giao hàng tiêu chuẩn/nhanh và **Nhận miễn phí tại Quầy Linh kiện HUIT**.
- **Đa kênh thanh toán & Công nợ PO B2B**: Chuyển khoản ngân hàng, VNPay, MoMo, COD và **Purchase Order (PO Credit Net-30)** dành cho doanh nghiệp B2B đã duyệt hạn mức tín dụng.
- **Mô hình Tồn kho Reserved Stock & Sổ cái (Stock Ledger)**: Kiểm soát chặt chẽ `on_hand` / `reserved`, lịch sử xuất nhập kho, cảnh báo dưới ngưỡng (`low_stock_threshold`) và ACID multi-document transactions trên MongoDB Atlas Replica Set.
- **Địa chỉ hành chính 2 cấp Việt Nam 2026**: Tích hợp đầy đủ bộ dữ liệu **3.355 đơn vị hành chính (Tỉnh/TP → Phường/Xã/Đặc khu)** theo Luật 72/2025/QH15 & QĐ 19/2025/QĐ-TTg.
- **Xác thực Firebase Google OAuth2 & Bảo mật 2FA**: Đăng nhập Google qua `kreait/firebase-php` (xác thực public X.509 cert không cần file key trên disk — tối ưu cho Vercel), hỗ trợ TOTP/Email 2FA và quản lý phiên đăng nhập.

### 📊 3. Backoffice Quản trị 9 Phân hệ & Biểu đồ trực quan
- **Dashboard Tổng quan (`/admin`) tích hợp 5 biểu đồ `Chart.js` thời gian thực từ MongoDB Atlas**:
  1. Doanh thu & Lưu lượng đơn hàng 14 ngày gần nhất (Line + Bar 2 trục tung)
  2. Phân bổ trạng thái đơn hàng (Doughnut)
  3. Doanh thu theo danh mục linh kiện (Horizontal Bar)
  4. Top 6 mã linh kiện (SKU) bán chạy nhất
  5. Cơ cấu phương thức thanh toán & nhóm tài khoản (HUIT / B2B / Cá nhân)
- **9 Module vận hành chuẩn RBAC**: Dashboard, Sản phẩm & Thông số, Danh mục/Thuộc tính/Hãng, Kho hàng & Sổ cái, Đơn hàng & Vận đơn, Báo giá RFQ & Đổi trả RMA, Khách hàng & Duyệt HUIT/B2B/Hạn mức PO, Khuyến mãi & CMS, Phân quyền RBAC / Cấu hình Runtime / Audit Logs.

### 🤖 4. Trợ lý Kỹ thuật AI tích hợp n8n Webhook
- Floating Chat Widget tích hợp sẵn trên Storefront, gọi qua **server-side proxy** (`POST /api/chatbot/message`) — giấu hoàn toàn `N8N_WEBHOOK_URL` và `N8N_WEBHOOK_AUTH_TOKEN`, bảo vệ CSRF + Rate Limit `20 req/phút`.
- Đính kèm sẵn workflow chuẩn để import 1 click vào n8n tại [`n8n/elecweb-huit-chatbot-workflow.json`](n8n/elecweb-huit-chatbot-workflow.json) (AI Agent + Google Gemini + Window Memory theo `sessionId` + Tool tra cứu trực tiếp catalog ElecWeb).

---

## 🏗️ Kiến trúc hệ thống

```mermaid
flowchart LR
    User["Trình duyệt / Mobile"] --> Edge["Vercel Edge CDN<br/>(Vite Assets, Favicon, Static)"]
    User --> Fn["Vercel Serverless PHP 8.5<br/>(vercel-php@0.9.0 · Laravel 13)"]

    Fn --> Atlas[("MongoDB Cloud Atlas<br/>57 Collections · Replica Set<br/>Data · Sessions · Cache")]
    Fn --> Cloud["Cloudinary CDN<br/>(27+ ảnh PNG tách nền<br/>Signed SHA-1 Upload)"]
    Fn --> Firebase["Firebase Auth<br/>(Google OAuth2 RS256)"]
    Fn --> N8N["n8n AI Workflow<br/>(Webhook + Gemini Agent)"]
    N8N -. "GET /api/search/suggest" .-> Fn
```

---

## 🛠️ Công nghệ sử dụng

| Lớp | Công nghệ |
|---|---|
| **Backend** | Laravel `13.x`, PHP `8.3 – 8.5`, `mongodb/laravel-mongodb 5.13` |
| **Database / Session / Cache** | **MongoDB Cloud (Atlas)** — auto-increment integer `_id` qua `_counters`, partial unique indexes, TTL indexes, nested transactions |
| **Frontend** | Blade Components, Tailwind CSS `4.x`, Vite `8.x`, Vanilla ES Modules, `Chart.js 4.x` |
| **Media & Ảnh sản phẩm** | **Cloudinary** Signed Upload API + tự động tách nền PNG (`ProductImageBackgroundRemover`) |
| **Authentication** | Laravel Session Auth (MongoDB) + Firebase Google OAuth2 (`kreait/firebase-php`) + 2FA (TOTP/Email) |
| **AI Chatbot** | **n8n** Webhook Proxy + Workflow JSON mẫu (`Google Gemini` + Catalog Search Tool) |
| **Deployment** | **Vercel** (`vercel-php@0.9.0`, `/tmp` writable storage, Edge CDN caching) |

---

## 📁 Cấu trúc thư mục tinh gọn

```text
ElecWeb/
├── api/index.php                   # Entrypoint Vercel Serverless (cấu hình /tmp storage & cache)
├── app/
│   ├── Console/Commands/           # mongodb:check, products:sync-cloudinary, products:import-images
│   ├── Database/                   # MongoConnection (nested tx), MongoSequence, PresenceVerifier
│   ├── Enums/                      # State machines: OrderStatus, PaymentStatus, RfqStatus, RmaStatus...
│   ├── Http/Controllers/           # Storefront, Commerce, Account, Tools, Admin, Backoffice, Api
│   ├── Models/                     # 45+ MongoDB Eloquent Models (kế thừa BaseMongoModel)
│   └── Services/                   # Catalog, Cart, Checkout, Inventory, Payments, Media, Chatbot...
├── config/                         # database, cache, session, queue, media, services, commerce
├── database/
│   ├── data/                       # Dataset địa chỉ hành chính 2 cấp VN 2026 (3.355 đơn vị)
│   ├── migrations/                 # MongoDB Collections, Partial Unique & TTL Indexes
│   └── seeders/                    # Rbac, Catalog (27 SKU + link Cloudinary), Meta, VnAdminUnit, DemoActivity
├── n8n/                            # File JSON import workflow n8n & hướng dẫn cài đặt
├── public/                         # favicon.svg / .ico / .png, apple-touch-icon, logo SVG
├── resources/
│   ├── css/                        # Tailwind CSS 4 + Design Tokens
│   ├── js/modules/                 # Omnibox Search, Catalog, Cart/Checkout, Admin Charts, n8n Chatbot...
│   └── views/                      # Storefront, Account (9 modules), Backoffice (9 modules)
├── routes/                         # web, commerce, account, backoffice, admin, tools, addresses
├── tests/                          # Unit & Feature tests (PHPUnit 12)
├── vercel.json                     # Cấu hình Vercel Serverless PHP 8.5 + Edge CDN routes
├── .vercelignore                   # Tối ưu dung lượng bundle deploy Vercel
└── .env.example                    # Mẫu cấu hình MongoDB Atlas, Cloudinary, Firebase, n8n
```

---

## 🚀 Cài đặt & Chạy trên máy Local

### 1. Yêu cầu môi trường
- **PHP `>= 8.3`** (khuyên dùng `8.5`) kèm extension **`mongodb`**, `bcmath`, `gd`, `mbstring`, `openssl`, `curl`, `fileinfo`
- **Composer `>= 2.x`**, **Node.js `>= 20`**, **npm**
- Cluster **MongoDB Cloud (Atlas)** (gói miễn phí M0 hoạt động đầy đủ ACID transactions)

### 2. Cài đặt nhanh
```bash
git clone <repo-url> ElecWeb
cd ElecWeb

composer install
npm install
cp .env.example .env
php artisan key:generate
```

### 3. Cấu hình `.env`
Điền các biến kết nối trong `.env` (tuyệt đối **không commit `.env`**):
```dotenv
DB_CONNECTION=mongodb
MONGODB_URI="mongodb+srv://<username>:<password>@<cluster>.mongodb.net/?retryWrites=true&w=majority&appName=ElecWeb"
MONGODB_DATABASE=elecweb_huit

SESSION_DRIVER=mongodb
SESSION_CONNECTION=mongodb
CACHE_STORE=mongodb
QUEUE_CONNECTION=sync

# Tài khoản Super Admin khởi tạo khi seed
ELECWEB_ADMIN_EMAIL=admin@elecweb.huit.vn
ELECWEB_ADMIN_PASSWORD=<mat-khau-manh>

# Cloudinary (upload ảnh sản phẩm & CMS)
MEDIA_PUBLIC_DRIVER=cloudinary
MEDIA_AUTO_REMOVE_BG=true
CLOUDINARY_CLOUD_NAME=<cloud_name>
CLOUDINARY_API_KEY=<api_key>
CLOUDINARY_API_SECRET=<api_secret>
```

### 4. Kiểm tra kết nối, khởi tạo Index & Seed dữ liệu
```bash
# 1. Kiểm tra kết nối & Replica Set trên MongoDB Atlas
php artisan mongodb:check

# 2. Tạo toàn bộ 57 collections, unique/compound & TTL indexes
php artisan migrate --force

# 3. Seed RBAC, 27 sản phẩm (kèm ảnh Cloudinary PNG), 3.355 địa chỉ VN 2026 & dữ liệu mẫu
php artisan db:seed --force

# 4. Build frontend assets & chạy server
npm run build
php artisan serve
```

---

## ☁️ Hướng dẫn Deploy lên Vercel

Dự án đã được cấu hình sẵn [`vercel.json`](vercel.json), [`api/index.php`](api/index.php) và [`.vercelignore`](.vercelignore) để deploy trực tiếp từ GitHub lên **Vercel** (tự chạy `npm run build` và `composer install` trong quá trình build).

### 1. Mở IP trên MongoDB Atlas
Vào **MongoDB Atlas → Network Access → Add IP Address → Allow Access from Anywhere (`0.0.0.0/0`)** để Vercel Serverless Functions kết nối được.

### 2. Thiết lập Environment Variables trên Vercel
Vào **Vercel Project Settings → Environment Variables** và thêm:

| Biến môi trường | Giá trị khuyên dùng | Bắt buộc |
|---|---|:---:|
| `APP_KEY` | Output từ `php artisan key:generate --show` | ✅ |
| `APP_URL` | `https://<ten-du-an>.vercel.app` | ✅ |
| `MONGODB_URI` | Chuỗi `mongodb+srv://...` từ MongoDB Atlas | ✅ |
| `MONGODB_DATABASE` | `elecweb_huit` | ✅ |
| `SESSION_SECURE_COOKIE` | `true` | ✅ |
| `CLOUDINARY_CLOUD_NAME` / `API_KEY` / `API_SECRET` | Thông tin Cloudinary của bạn | Tùy chọn |
| `FIREBASE_GOOGLE_AUTH_ENABLED` & `FIREBASE_*` | Bật đăng nhập Google (nhớ thêm domain Vercel vào Firebase Authorized Domains) | Tùy chọn |
| `N8N_CHATBOT_ENABLED` & `N8N_WEBHOOK_*` | Bật Chatbot AI n8n trên Storefront | Tùy chọn |

---

## 🤖 Cài đặt Chatbot AI n8n

1. Import file [`n8n/elecweb-huit-chatbot-workflow.json`](n8n/elecweb-huit-chatbot-workflow.json) vào n8n.
2. Gắn API key **Google Gemini** cho node *Google Gemini Chat Model* và cập nhật domain web của bạn trong node *`search_elecweb_catalog`*.
3. Kích hoạt workflow, copy Production Webhook URL dán vào `N8N_WEBHOOK_URL` và đặt `N8N_CHATBOT_ENABLED=true`.
4. Chi tiết xem tại [`n8n/README.md`](n8n/README.md).

---

## 🧰 Các lệnh Artisan hữu ích

| Lệnh | Công dụng |
|---|---|
| `php artisan mongodb:check` | Kiểm tra ping, Replica Set và số lượng collection trên MongoDB Atlas |
| `php artisan products:sync-cloudinary --dir=/path/to/imgs` | Tự tách nền PNG, đẩy ảnh lên Cloudinary, cập nhật MongoDB & dọn dữ liệu ảnh cũ |
| `php artisan db:seed --class=DemoActivitySeeder --force` | Seed/cập nhật dữ liệu demo (đơn hàng 14 ngày, khách hàng, RFQ, RMA, BOM, Audit Logs) |
| `php artisan test tests/Unit` | Chạy bộ kiểm thử đơn vị (domain invariants, Cloudinary upload, n8n chatbot) |

---

## 👥 Tài khoản Demo (Môi trường phát triển / Thuyết trình)

> **Lưu ý bảo mật:** Mật khẩu mặc định của các tài khoản demo trong `DemoActivitySeeder` được đọc từ `ELECWEB_DEMO_PASSWORD` (mặc định `ElecWeb@2026!`). **Luôn đổi mật khẩu mạnh hoặc không chạy `DemoActivitySeeder` ở môi trường vận hành thực tế.**

| Vai trò | Email | Quyền truy cập |
|---|---|---|
| **Super Admin** | Theo `ELECWEB_ADMIN_EMAIL` trong `.env` | Toàn quyền 9 phân hệ `/admin` |
| **Quản lý Kho / Catalog** | `kho@elecweb.huit.vn` | Sản phẩm, Danh mục, Kho hàng, CMS |
| **Nhân viên Đơn hàng / CSKH** | `cskh@elecweb.huit.vn` | Đơn hàng, RFQ, RMA, Duyệt HUIT/B2B |
| **Kế toán** | `ketoan@elecweb.huit.vn` | Duyệt PO/Công nợ, Khuyến mãi, Audit Logs |
| **Sinh viên HUIT (đã xác minh)** | `2001230101@huit.edu.vn` | Áp mã `HUITSV10`, nhận hàng tại quầy HUIT |
| **Doanh nghiệp B2B (có hạn mức PO)** | `purchasing@saigonautomation.vn` | Áp mã `B2BTECH15`, thanh toán PO Net-30, hóa đơn VAT |

---

<div align="center">
  <sub>Phát triển cho đồ án <strong>ElecWeb HUIT</strong> · 140 Lê Trọng Tấn, Tân Phú, TP. Hồ Chí Minh</sub>
</div>
