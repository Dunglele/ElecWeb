<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Enums\StockMovementType;
use App\Models\Address;
use App\Models\AuditLog;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\CmsContent;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CreditAccount;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PoCreditTransaction;
use App\Models\Product;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Rma;
use App\Models\RmaItem;
use App\Models\Role;
use App\Models\StockLedger;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserVerification;
use App\Models\VatProfile;
use App\Models\Watchlist;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds rich, realistic ElecWeb HUIT operational data (users, staff, HUIT/B2B verifications,
 * 28 orders over the last 14 days, payments, low-stock alerts, RFQs, RMAs, BOMs, watchlists,
 * coupons, CMS technical guides, support tickets, and audit logs) idempotently on MongoDB Atlas.
 */
class DemoActivitySeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->whereHas('roles', static fn ($q) => $q->where('name', 'super_admin'))->first()
            ?? User::query()->first();

        $productsBySku = Product::query()->with(['priceTiers', 'inventoryBalance'])->get()->keyBy('elecweb_sku');
        if ($productsBySku->isEmpty()) {
            return;
        }

        $users = $this->seedUsersAndStaff($admin);
        $this->seedVerificationsAndCreditAccounts($users, $admin);
        $coupons = $this->seedExtraCouponsAndCms();
        $orders = $this->seedOrdersOverLast14Days($users, $productsBySku, $coupons, $admin);
        $this->seedLowStockAlerts($productsBySku, $admin);
        $this->seedRfqs($users, $productsBySku, $admin);
        $this->seedRmas($orders, $admin);
        $this->seedBomsAndWatchlists($users, $productsBySku);
        $this->seedSupportTicketsAndAuditLogs($users, $orders, $admin);
    }

    /**
     * @return array<string, User>
     */
    private function seedUsersAndStaff(?User $admin): array
    {
        $demoPassword = (string) env('ELECWEB_DEMO_PASSWORD', 'ElecWeb@2026!');

        $staffSpecs = [
            'staff_kho' => [
                'name' => 'Trần Minh Khôi',
                'email' => 'kho@elecweb.huit.vn',
                'phone' => '0908111201',
                'account_type' => 'individual',
                'role' => 'catalog_inventory_manager',
            ],
            'staff_cskh' => [
                'name' => 'Nguyễn Thảo Vy',
                'email' => 'cskh@elecweb.huit.vn',
                'phone' => '0908111202',
                'account_type' => 'individual',
                'role' => 'order_cs_staff',
            ],
            'staff_ketoan' => [
                'name' => 'Lê Hoàng Phương',
                'email' => 'ketoan@elecweb.huit.vn',
                'phone' => '0908111203',
                'account_type' => 'individual',
                'role' => 'accountant',
            ],
        ];

        $rolesByName = Role::query()->get()->keyBy('name');
        $users = [];

        foreach ($staffSpecs as $key => $spec) {
            $user = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => $demoPassword,
                    'phone' => $spec['phone'],
                    'account_type' => $spec['account_type'],
                    'is_active' => true,
                    'email_verified_at' => now()->subDays(30),
                    'last_login_at' => now()->subHours(random_int(1, 36)),
                    'last_login_ip' => '113.161.72.'.random_int(10, 99),
                ]
            );
            if (isset($rolesByName[$spec['role']])) {
                $user->roles()->syncWithoutDetaching([(int) $rolesByName[$spec['role']]->id]);
            }
            $users[$key] = $user;
        }

        $customerSpecs = [
            'sv_an' => [
                'name' => 'Nguyễn Văn An',
                'email' => '2001230101@huit.edu.vn',
                'phone' => '0912345601',
                'account_type' => 'huit_student',
                'student_or_staff_code' => '2001230101',
                'faculty_or_lab' => 'Khoa Công nghệ Điện - Điện tử',
                'huit_verified_at' => now()->subDays(20),
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Tây Thạnh',
                'street' => '140 Lê Trọng Tấn, Khu thực hành B',
            ],
            'sv_linh' => [
                'name' => 'Phạm Thùy Linh',
                'email' => '2001230245@huit.edu.vn',
                'phone' => '0912345602',
                'account_type' => 'huit_student',
                'student_or_staff_code' => '2001230245',
                'faculty_or_lab' => 'Khoa Công nghệ Thông tin — CLB IoT',
                'huit_verified_at' => now()->subDays(16),
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Sơn Kỳ',
                'street' => '28 Tân Kỳ Tân Quý',
            ],
            'gv_hung' => [
                'name' => 'TS. Trần Việt Hưng',
                'email' => 'hungtv@huit.edu.vn',
                'phone' => '0912345603',
                'account_type' => 'huit_lecturer',
                'student_or_staff_code' => 'GV-HUIT-042',
                'faculty_or_lab' => 'Lab Nghiên cứu Robotics & Tự động hóa HUIT',
                'huit_verified_at' => now()->subDays(25),
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Tây Thạnh',
                'street' => 'Phòng Lab C302, 140 Lê Trọng Tấn',
            ],
            'sv_khoa_pending' => [
                'name' => 'Đỗ Đăng Khoa',
                'email' => '2001240512@huit.edu.vn',
                'phone' => '0912345604',
                'account_type' => 'huit_student',
                'student_or_staff_code' => '2001240512',
                'faculty_or_lab' => 'Khoa Cơ khí — Chế tạo máy',
                'huit_verified_at' => null,
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Tân Sơn Nhì',
                'street' => '85 Trường Chinh',
            ],
            'sv_minh_pending' => [
                'name' => 'Võ Nhật Minh',
                'email' => '2001240889@huit.edu.vn',
                'phone' => '0912345605',
                'account_type' => 'huit_student',
                'student_or_staff_code' => '2001240889',
                'faculty_or_lab' => 'Khoa Công nghệ Điện - Điện tử',
                'huit_verified_at' => null,
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Phú Thọ Hòa',
                'street' => '412 Lũy Bán Bích',
            ],
            'b2b_saigon' => [
                'name' => 'Lê Quốc Bảo (Tự động hóa Sài Gòn)',
                'email' => 'purchasing@saigonautomation.vn',
                'phone' => '0909887701',
                'account_type' => 'b2b',
                'company_name' => 'Công ty TNHH Tự động hóa Sài Gòn',
                'tax_code' => '0315224891',
                'b2b_verified_at' => now()->subDays(22),
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Tân Thuận',
                'street' => 'Lô B4, KCX Tân Thuận',
            ],
            'b2b_iotvn' => [
                'name' => 'Hoàng Gia Huy (IoT Việt Nam)',
                'email' => 'supply@iotvietnam.com.vn',
                'phone' => '0909887702',
                'account_type' => 'b2b',
                'company_name' => 'Công ty Cổ phần Giải pháp IoT Việt Nam',
                'tax_code' => '0317901452',
                'b2b_verified_at' => now()->subDays(18),
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Tăng Nhơn Phú',
                'street' => 'Lô I3-2, Khu Công nghệ cao TP.HCM',
            ],
            'b2b_medtech_pending' => [
                'name' => 'Ngô Thanh Tùng (Y tế Phương Nam)',
                'email' => 'procurement@phuongnammed.vn',
                'phone' => '0909887703',
                'account_type' => 'b2b',
                'company_name' => 'Công ty TNHH Thiết bị Y tế Phương Nam',
                'tax_code' => '0318445210',
                'b2b_verified_at' => null,
                'province' => 'Thành phố Đà Nẵng',
                'ward' => 'Phường Hải Châu',
                'street' => '128 Nguyễn Văn Linh',
            ],
            'b2b_solar_pending' => [
                'name' => 'Bùi Hữu Nghĩa (Năng lượng Xanh Mekong)',
                'email' => 'muahang@mekonggreenpower.vn',
                'phone' => '0909887704',
                'account_type' => 'b2b',
                'company_name' => 'Công ty CP Năng lượng Xanh Mekong',
                'tax_code' => '0319012784',
                'b2b_verified_at' => null,
                'province' => 'Thành phố Hà Nội',
                'ward' => 'Phường Cầu Giấy',
                'street' => 'Tầng 8, Tòa nhà TechHub Duy Tân',
            ],
            'ind_duy' => [
                'name' => 'Trương Khánh Duy',
                'email' => 'khanhduy.embedded@gmail.com',
                'phone' => '0938123401',
                'account_type' => 'individual',
                'specialization' => 'Kỹ sư thiết kế PCB & Firmware STM32',
                'province' => 'Thành phố Hồ Chí Minh',
                'ward' => 'Phường Bến Nghé',
                'street' => '72 Lê Thánh Tôn',
            ],
            'ind_nam' => [
                'name' => 'Đặng Hải Nam',
                'email' => 'hainam.maker@gmail.com',
                'phone' => '0938123402',
                'account_type' => 'individual',
                'specialization' => 'Nghiên cứu phần cứng ESP32 & Smart Home',
                'province' => 'Thành phố Hà Nội',
                'ward' => 'Phường Bách Khoa',
                'street' => '19 Tạ Quang Bửu',
            ],
        ];

        foreach ($customerSpecs as $key => $spec) {
            $user = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => $demoPassword,
                    'phone' => $spec['phone'],
                    'account_type' => $spec['account_type'],
                    'student_or_staff_code' => $spec['student_or_staff_code'] ?? null,
                    'faculty_or_lab' => $spec['faculty_or_lab'] ?? null,
                    'company_name' => $spec['company_name'] ?? null,
                    'tax_code' => $spec['tax_code'] ?? null,
                    'specialization' => $spec['specialization'] ?? null,
                    'is_active' => true,
                    'email_verified_at' => now()->subDays(28),
                    'huit_verified_at' => $spec['huit_verified_at'] ?? null,
                    'b2b_verified_at' => $spec['b2b_verified_at'] ?? null,
                    'last_login_at' => now()->subHours(random_int(1, 72)),
                    'last_login_ip' => '14.161.48.'.random_int(10, 220),
                ]
            );

            Address::updateOrCreate(
                ['user_id' => $user->id, 'is_default' => true],
                [
                    'label' => $spec['account_type'] === 'b2b' ? 'Văn phòng / Kho nhận hàng' : 'Địa chỉ nhận hàng mặc định',
                    'recipient_name' => $spec['name'],
                    'phone' => $spec['phone'],
                    'email' => $spec['email'],
                    'province' => $spec['province'],
                    'ward' => $spec['ward'],
                    'address_model' => Address::MODEL_VN_2LEVEL,
                    'address_dataset_version' => 'v5.2.0',
                    'street_address' => $spec['street'],
                ]
            );

            UserNotificationPreference::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'email_order_updates' => true,
                    'email_stock_alerts' => true,
                    'email_rfq_updates' => true,
                    'email_rma_updates' => true,
                    'email_promotions' => true,
                    'preferred_locale' => 'vi',
                    'preferred_currency' => 'VND',
                    'preferred_vat_mode' => $spec['account_type'] === 'b2b' ? 'excl' : 'incl',
                ]
            );

            if (! empty($spec['company_name']) && ! empty($spec['tax_code'])) {
                VatProfile::updateOrCreate(
                    ['user_id' => $user->id, 'tax_code' => $spec['tax_code']],
                    [
                        'company_name' => $spec['company_name'],
                        'registered_address' => $spec['street'].', '.$spec['ward'].', '.$spec['province'],
                        'province_name' => $spec['province'],
                        'ward_name' => $spec['ward'],
                        'address_dataset_version' => 'v5.2.0',
                        'invoice_email' => $spec['email'],
                        'is_default' => true,
                    ]
                );
            }

            $users[$key] = $user;
        }

        if ($admin !== null) {
            $users['admin'] = $admin;
        }

        return $users;
    }

    /**
     * @param  array<string, User>  $users
     */
    private function seedVerificationsAndCreditAccounts(array $users, ?User $admin): void
    {
        $verifications = [
            ['user' => 'sv_an', 'type' => 'huit_email', 'status' => 'approved', 'ident' => '2001230101'],
            ['user' => 'sv_linh', 'type' => 'huit_card', 'status' => 'approved', 'ident' => '2001230245'],
            ['user' => 'gv_hung', 'type' => 'huit_email', 'status' => 'approved', 'ident' => 'GV-HUIT-042'],
            ['user' => 'sv_khoa_pending', 'type' => 'huit_card', 'status' => 'pending', 'ident' => '2001240512'],
            ['user' => 'sv_minh_pending', 'type' => 'huit_email', 'status' => 'pending', 'ident' => '2001240889'],
            ['user' => 'b2b_saigon', 'type' => 'b2b_tax_code', 'status' => 'approved', 'ident' => '0315224891'],
            ['user' => 'b2b_iotvn', 'type' => 'b2b_tax_code', 'status' => 'approved', 'ident' => '0317901452'],
            ['user' => 'b2b_medtech_pending', 'type' => 'b2b_tax_code', 'status' => 'pending', 'ident' => '0318445210'],
            ['user' => 'b2b_solar_pending', 'type' => 'b2b_tax_code', 'status' => 'pending', 'ident' => '0319012784'],
        ];

        foreach ($verifications as $v) {
            $u = $users[$v['user']] ?? null;
            if ($u === null) {
                continue;
            }
            UserVerification::updateOrCreate(
                ['user_id' => $u->id, 'verification_type' => $v['type']],
                [
                    'status' => $v['status'],
                    'submitted_identifier' => $v['ident'],
                    'reviewed_by' => $v['status'] === 'approved' ? $admin?->id : null,
                    'reviewed_at' => $v['status'] === 'approved' ? now()->subDays(12) : null,
                    'metadata_json' => ['source' => 'demo_seeder'],
                ]
            );
        }

        // B2B PO Credit Accounts
        $credits = [
            ['user' => 'b2b_saigon', 'limit' => '150000000.00', 'used' => '28450000.00', 'days' => 30],
            ['user' => 'b2b_iotvn', 'limit' => '100000000.00', 'used' => '19200000.00', 'days' => 30],
        ];

        foreach ($credits as $c) {
            $u = $users[$c['user']] ?? null;
            if ($u === null) {
                continue;
            }
            CreditAccount::updateOrCreate(
                ['user_id' => $u->id],
                [
                    'status' => 'active',
                    'credit_limit' => $c['limit'],
                    'credit_used' => $c['used'],
                    'payment_terms_days' => $c['days'],
                    'approved_by' => $admin?->id,
                    'approved_at' => now()->subDays(15),
                    'notes' => 'Hạn mức công nợ PO Net-30 được duyệt cho khách hàng doanh nghiệp B2B.',
                ]
            );
        }
    }

    /**
     * @return array<string, Coupon>
     */
    private function seedExtraCouponsAndCms(): array
    {
        Coupon::updateOrCreate(
            ['code' => 'B2BTECH15'],
            [
                'name' => 'Chiết khấu Doanh nghiệp B2B 15% đơn linh kiện công nghiệp',
                'description' => 'Áp dụng cho tài khoản B2B đã xác minh MST khi đặt đơn từ 3.000.000đ.',
                'discount_type' => 'percent',
                'discount_value' => '15.00',
                'max_discount_amount' => '1500000.00',
                'min_order_amount' => '3000000.00',
                'eligible_account_type' => 'b2b',
                'usage_limit' => 100,
                'per_user_limit' => 5,
                'is_active' => true,
            ]
        );

        Coupon::updateOrCreate(
            ['code' => 'FREESHIPHUIT'],
            [
                'name' => 'Giảm 30.000đ phí vận chuyển toàn quốc',
                'description' => 'Ưu đãi vận chuyển cho đơn hàng từ 250.000đ.',
                'discount_type' => 'fixed',
                'discount_value' => '30000.00',
                'max_discount_amount' => '30000.00',
                'min_order_amount' => '250000.00',
                'eligible_account_type' => 'all',
                'usage_limit' => 300,
                'per_user_limit' => 3,
                'is_active' => true,
            ]
        );

        $cmsItems = [
            [
                'slug' => 'guide-chon-mcu-stm32-va-esp32-s3',
                'type' => 'guide',
                'title' => 'Hướng dẫn chọn vi điều khiển STM32F407 vs ESP32-S3 cho đồ án IoT & Điều khiển công nghiệp',
                'summary' => 'So sánh hiệu năng FPU, ngoại vi CAN/Ethernet, kết nối Wi-Fi/BLE và cấu hình mạch nạp STLINK-V3MINIE.',
                'body' => "1. Khi nào chọn STM32F407VGT6: Ứng dụng điều khiển động cơ, đọc encoder tốc độ cao, cần CAN Bus/Ethernet và độ ổn định công nghiệp.\n2. Khi nào chọn ESP32-S3-DevKitC-1: Ứng dụng AIoT biên, cần Wi-Fi/BLE 5 tích hợp, 8MB PSRAM và giao tiếp màn hình/camera.\n3. Lưu ý nguồn 3.3V: Sử dụng tụ lọc MLCC 100nF (GRM188R71H104KA93D) sát từng cặp chân VDD/VSS.",
                'status' => 'published',
                'sort_order' => 1,
            ],
            [
                'slug' => 'guide-thiet-ke-mach-nguon-buck-lm2596s',
                'type' => 'guide',
                'title' => 'Thiết kế mạch hạ áp 24V xuống 5V 3A ổn định với LM2596S-5.0 & bộ nguồn Mean Well',
                'summary' => 'Cách tính cuộn cảm, tụ lọc đầu vào/ra và giải nhiệt PCB cho gói TO-263.',
                'body' => "LM2596S-5.0 hoạt động ở tần số 150kHz giúp giảm kích thước cuộn cảm xuống 33µH. Đặt diode Schottky gần chân OUT và vùng đồng tản nhiệt rộng dưới tab GND để giảm nhiệt độ hoạt động.",
                'status' => 'published',
                'sort_order' => 2,
            ],
            [
                'slug' => 'guide-do-dong-chinh-xac-voi-ina219-va-tmp117',
                'type' => 'guide',
                'title' => 'Giám sát công suất & nhiệt độ độ chính xác cao ±0.1°C với INA219 và TMP117 qua I2C',
                'summary' => 'Kỹ thuật chọn điện trở shunt, chống nhiễu đường bus I2C bằng điện trở kéo lên 10kΩ Vishay 0603.',
                'body' => "TMP117 đạt độ chính xác ±0.1°C mà không cần hiệu chuẩn lại, lý tưởng cho thiết bị y tế và tủ sấy phòng lab. Kết hợp cùng INA219 giúp giám sát dòng và áp thời gian thực trên cùng 1 bus I2C.",
                'status' => 'published',
                'sort_order' => 3,
            ],
            [
                'slug' => 'banner-uu-dai-linh-kien-huit-2026',
                'type' => 'banner',
                'title' => 'Ưu đãi mùa Đồ án & Nghiên cứu khoa học HUIT 2026 — Giảm 10% mã HUITSV10',
                'summary' => 'Hơn 27+ mã linh kiện chính hãng ST, TI, Espressif, Omron, Mean Well sẵn kho giao trong ngày.',
                'body' => 'Nhập mã HUITSV10 khi thanh toán để nhận ưu đãi sinh viên/giảng viên HUIT.',
                'status' => 'published',
                'sort_order' => 1,
            ],
        ];

        foreach ($cmsItems as $cms) {
            CmsContent::updateOrCreate(
                ['slug' => $cms['slug']],
                array_merge($cms, ['published_at' => now()->subDays(5)])
            );
        }

        return Coupon::query()->get()->keyBy('code')->all();
    }

    /**
     * @param  array<string, User>  $users
     * @param  \Illuminate\Support\Collection<string, Product>  $productsBySku
     * @param  array<string, Coupon>  $coupons
     * @return list<Order>
     */
    private function seedOrdersOverLast14Days(array $users, $productsBySku, array $coupons, ?User $admin): array
    {
        // 28 orders spread across the last 13 days + today for rich 14-day chart curves
        $orderSpecs = [
            // [code, daysAgo, userKey, status, payStatus, payMethod, shipping, couponCode, [[sku, qty], ...]]
            ['EW-202612-0001', 13, 'sv_an', OrderStatus::Completed, 'paid', 'momo', 'huit_pickup', 'HUITSV10', [['EW-MCU-STM32F407VGT6', 2], ['EW-TLS-STLINK-V3MINIE', 1], ['EW-CAP-GRM188R71H104KA93D', 100]]],
            ['EW-202612-0002', 13, 'b2b_saigon', OrderStatus::Completed, 'paid', 'bank_transfer', 'standard', 'B2BTECH15', [['EW-PWR-LRS-150-24', 12], ['EW-PWR-HDR-60-24', 8], ['EW-RLY-G5LE-14-DC5', 40]]],
            ['EW-202612-0003', 12, 'ind_duy', OrderStatus::Completed, 'paid', 'vnpay', 'express', null, [['EW-KIT-NUCLEO-F446RE', 2], ['EW-SNS-INA219AIDCNR', 10], ['EW-RES-CRCW060310K0FKEA', 200]]],
            ['EW-202612-0004', 11, 'gv_hung', OrderStatus::Completed, 'paid', 'bank_transfer', 'huit_pickup', 'HUITSV10', [['EW-KIT-ESP32-S3-DEVKITC-1', 10], ['EW-SNS-VL53L0XCXV0DH', 15], ['EW-TLS-ESD-MAT-6040', 4]]],
            ['EW-202612-0005', 11, 'sv_linh', OrderStatus::Completed, 'paid', 'momo', 'huit_pickup', 'HUITSV10', [['EW-IOT-ESP32-WROOM-32E', 6], ['EW-CON-2305018-2', 15], ['EW-SWT-B3F-1000', 30]]],
            ['EW-202612-0006', 10, 'b2b_iotvn', OrderStatus::Completed, 'paid', 'po_credit', 'express', 'B2BTECH15', [['EW-IOT-ESP32-C6-WROOM-1', 50], ['EW-SNS-TMP117AIDRVR', 25], ['EW-CON-2305018-2', 60]]],
            ['EW-202612-0007', 9, 'ind_nam', OrderStatus::Completed, 'paid', 'cod', 'standard', 'ELECWEB50K', [['EW-KIT-ESP32-S3-DEVKITC-1', 3], ['EW-RLY-G3MB-202P-DC5', 10], ['EW-CON-282836-2', 20]]],
            ['EW-202612-0008', 9, 'b2b_saigon', OrderStatus::Completed, 'paid', 'po_credit', 'standard', null, [['EW-PWR-DDR-30G-5', 15], ['EW-MOS-IRLZ44NPBF', 50], ['EW-IC-LM2596S-5.0', 40]]],
            ['EW-202612-0009', 8, 'sv_an', OrderStatus::Completed, 'paid', 'vnpay', 'huit_pickup', 'HUITSV10', [['EW-MCU-STM32F103C8T6', 8], ['EW-CON-5-146280-4', 25], ['EW-RES-CRCW08051K00FKEA', 150]]],
            ['EW-202612-0010', 7, 'b2b_iotvn', OrderStatus::Completed, 'paid', 'bank_transfer', 'express', 'B2BTECH15', [['EW-MCU-STM32F407VGT6', 25], ['EW-TLS-USB2ANY', 2], ['EW-CAP-GRM21BR61E106KA73L', 200]]],
            ['EW-202612-0011', 7, 'gv_hung', OrderStatus::Completed, 'paid', 'bank_transfer', 'huit_pickup', null, [['EW-KIT-NUCLEO-F446RE', 6], ['EW-TLS-STLINK-V3MINIE', 4], ['EW-SNS-TMP117AIDRVR', 10]]],
            ['EW-202612-0012', 6, 'ind_duy', OrderStatus::Delivered, 'paid', 'vnpay', 'express', 'ELECWEB50K', [['EW-PWR-LRS-150-24', 3], ['EW-RLY-G3MB-202P-DC5', 12], ['EW-CON-282836-2', 30]]],
            ['EW-202612-0013', 6, 'b2b_saigon', OrderStatus::Delivered, 'paid', 'po_credit', 'standard', null, [['EW-PWR-HDR-60-24', 18], ['EW-PWR-LRS-150-24', 10], ['EW-RLY-G5LE-14-DC5', 60]]],
            ['EW-202612-0014', 5, 'sv_linh', OrderStatus::Delivered, 'paid', 'momo', 'huit_pickup', 'HUITSV10', [['EW-KIT-ESP32-S3-DEVKITC-1', 2], ['EW-SNS-VL53L0XCXV0DH', 4], ['EW-SWT-B3F-1000', 20]]],
            ['EW-202612-0015', 5, 'b2b_medtech_pending', OrderStatus::Delivered, 'paid', 'bank_transfer', 'express', null, [['EW-SNS-TMP117AIDRVR', 30], ['EW-SNS-INA219AIDCNR', 20], ['EW-TLS-USB2ANY', 1]]],
            ['EW-202612-0016', 4, 'ind_nam', OrderStatus::Delivered, 'paid', 'cod', 'standard', 'FREESHIPHUIT', [['EW-IOT-ESP32-WROOM-32E', 10], ['EW-IC-LM2596S-5.0', 15], ['EW-MOS-IRLZ44NPBF', 20]]],
            ['EW-202612-0017', 4, 'b2b_iotvn', OrderStatus::Shipped, 'paid', 'vnpay', 'express', 'B2BTECH15', [['EW-IOT-ESP32-C6-WROOM-1', 40], ['EW-MCU-STM32F407VGT6', 15], ['EW-TLS-ESD-MAT-6040', 5]]],
            ['EW-202612-0018', 3, 'gv_hung', OrderStatus::Shipped, 'paid', 'bank_transfer', 'huit_pickup', 'HUITSV10', [['EW-KIT-NUCLEO-F446RE', 8], ['EW-TLS-STLINK-V3MINIE', 5]]],
            ['EW-202612-0019', 3, 'b2b_solar_pending', OrderStatus::Shipped, 'paid', 'bank_transfer', 'express', null, [['EW-PWR-DDR-30G-5', 12], ['EW-PWR-LRS-150-24', 8], ['EW-SNS-INA219AIDCNR', 30]]],
            ['EW-202612-0020', 2, 'sv_an', OrderStatus::Packed, 'paid', 'momo', 'huit_pickup', 'HUITSV10', [['EW-KIT-ESP32-S3-DEVKITC-1', 3], ['EW-SNS-VL53L0XCXV0DH', 5], ['EW-CON-5-146280-4', 30]]],
            ['EW-202612-0021', 2, 'b2b_saigon', OrderStatus::Packed, 'paid', 'bank_transfer', 'standard', 'B2BTECH15', [['EW-PWR-HDR-60-24', 14], ['EW-RLY-G3MB-202P-DC5', 30], ['EW-CON-282836-2', 80]]],
            ['EW-202612-0022', 1, 'ind_duy', OrderStatus::Picking, 'paid', 'vnpay', 'express', 'ELECWEB50K', [['EW-MCU-STM32F407VGT6', 6], ['EW-TLS-STLINK-V3MINIE', 2], ['EW-CAP-GRM188R71H104KA93D', 200]]],
            ['EW-202612-0023', 1, 'b2b_iotvn', OrderStatus::Picking, 'paid', 'po_credit', 'express', null, [['EW-IOT-ESP32-WROOM-32E', 35], ['EW-IOT-ESP32-C6-WROOM-1', 30], ['EW-CON-2305018-2', 50]]],
            ['EW-202612-0024', 1, 'sv_khoa_pending', OrderStatus::Confirmed, 'paid', 'momo', 'huit_pickup', null, [['EW-MCU-STM32F103C8T6', 5], ['EW-MOS-IRLZ44NPBF', 10], ['EW-SWT-B3F-1000', 40]]],
            ['EW-202612-0025', 0, 'gv_hung', OrderStatus::Confirmed, 'paid', 'vnpay', 'huit_pickup', 'HUITSV10', [['EW-TLS-USB2ANY', 2], ['EW-SNS-TMP117AIDRVR', 12], ['EW-TLS-ESD-MAT-6040', 3]]],
            ['EW-202612-0026', 0, 'b2b_saigon', OrderStatus::PendingPoApproval, 'unpaid', 'po_credit', 'standard', null, [['EW-PWR-LRS-150-24', 20], ['EW-PWR-DDR-30G-5', 16], ['EW-MCU-STM32F407VGT6', 20]]],
            ['EW-202612-0027', 0, 'ind_nam', OrderStatus::PendingConfirmation, 'unpaid', 'cod', 'standard', 'FREESHIPHUIT', [['EW-KIT-ESP32-S3-DEVKITC-1', 2], ['EW-RLY-G5LE-14-DC5', 10], ['EW-IC-LM2596S-5.0', 10]]],
            ['EW-202612-0028', 2, 'sv_minh_pending', OrderStatus::Cancelled, 'unpaid', 'cod', 'standard', null, [['EW-KIT-NUCLEO-F446RE', 1], ['EW-SWT-B3F-1000', 20]]],
        ];

        $orders = [];

        foreach ($orderSpecs as $idx => [$code, $daysAgo, $userKey, $status, $payStatus, $payMethod, $shipping, $couponCode, $lines]) {
            $user = $users[$userKey] ?? null;
            if ($user === null) {
                continue;
            }

            $createdAt = now()->subDays($daysAgo)->setTime(9 + ($idx % 10), ($idx * 17) % 60);
            $subtotal = 0.0;
            $hasEsd = false;
            $preparedItems = [];

            foreach ($lines as [$sku, $qty]) {
                /** @var Product|null $product */
                $product = $productsBySku->get($sku);
                if ($product === null) {
                    continue;
                }
                $tier = $product->resolveTierPricing($qty);
                $unitPrice = (float) $tier['unit_price'];
                $lineSub = round($unitPrice * $qty, 2);
                $lineVat = round($lineSub * 0.10, 2);
                $lineTotal = round($lineSub + $lineVat, 2);
                $subtotal += $lineSub;
                if ($product->esd_sensitive) {
                    $hasEsd = true;
                }

                $preparedItems[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'unit_price' => number_format($unitPrice, 4, '.', ''),
                    'tier_min_qty' => (int) ($tier['min_qty'] ?? 1),
                    'vat_amount' => number_format($lineVat, 2, '.', ''),
                    'line_subtotal' => number_format($lineSub, 2, '.', ''),
                    'line_total' => number_format($lineTotal, 2, '.', ''),
                ];
            }

            if ($preparedItems === []) {
                continue;
            }

            $coupon = $couponCode !== null ? ($coupons[$couponCode] ?? null) : null;
            $discount = 0.0;
            if ($coupon !== null) {
                if ($coupon->discount_type === 'percent') {
                    $discount = round($subtotal * ((float) $coupon->discount_value / 100.0), 2);
                    if ($coupon->max_discount_amount !== null) {
                        $discount = min($discount, (float) $coupon->max_discount_amount);
                    }
                } else {
                    $discount = min($subtotal, (float) $coupon->discount_value);
                }
            }

            $taxable = max(0.0, $subtotal - $discount);
            $vatAmount = round($taxable * 0.10, 2);
            $shippingFee = $shipping === 'huit_pickup' ? 0.0 : ($shipping === 'express' ? 45000.0 : 25000.0);
            $esdFee = $hasEsd ? 15000.0 : 0.0;
            $grandTotal = round($taxable + $vatAmount + $shippingFee + $esdFee, 2);

            $order = Order::updateOrCreate(
                ['order_code' => $code],
                [
                    'user_id' => $user->id,
                    'status' => $status,
                    'payment_status' => $payStatus,
                    'payment_method' => $payMethod,
                    'shipping_method' => $shipping,
                    'esd_packaging' => $hasEsd,
                    'requires_vat_invoice' => $user->account_type === 'b2b',
                    'currency' => 'VND',
                    'vat_mode' => $user->account_type === 'b2b' ? 'excl' : 'incl',
                    'vat_rate' => '0.1000',
                    'subtotal_amount' => number_format($subtotal, 2, '.', ''),
                    'discount_amount' => number_format($discount, 2, '.', ''),
                    'vat_amount' => number_format($vatAmount, 2, '.', ''),
                    'shipping_fee' => number_format($shippingFee, 2, '.', ''),
                    'esd_packaging_fee' => number_format($esdFee, 2, '.', ''),
                    'grand_total' => number_format($grandTotal, 2, '.', ''),
                    'refunded_amount' => '0.00',
                    'coupon_id' => $coupon?->id,
                    'coupon_code_snapshot' => $coupon?->code,
                    'po_number' => $payMethod === 'po_credit' ? 'PO-2026-'.str_pad((string) ($idx + 101), 4, '0', STR_PAD_LEFT) : null,
                    'po_approved_by' => ($payMethod === 'po_credit' && $status !== OrderStatus::PendingPoApproval) ? $admin?->id : null,
                    'po_approved_at' => ($payMethod === 'po_credit' && $status !== OrderStatus::PendingPoApproval) ? (clone $createdAt)->addHours(2) : null,
                    'carrier_name' => in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Completed], true) && $shipping !== 'huit_pickup' ? 'GHN Express' : null,
                    'tracking_number' => in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Completed], true) && $shipping !== 'huit_pickup' ? 'GHN'.str_pad((string) (880100 + $idx), 8, '0', STR_PAD_LEFT) : null,
                    'shipping_address_snapshot_json' => [
                        'recipient_name' => $user->name,
                        'phone' => $user->phone,
                        'address_line' => $shipping === 'huit_pickup' ? 'Quầy Hỗ trợ Linh kiện — 140 Lê Trọng Tấn, TP.HCM' : 'TP. Hồ Chí Minh',
                    ],
                    'paid_at' => $payStatus === 'paid' ? (clone $createdAt)->addMinutes(12) : null,
                    'shipped_at' => in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered, OrderStatus::Completed], true) ? (clone $createdAt)->addHours(8) : null,
                    'delivered_at' => in_array($status, [OrderStatus::Delivered, OrderStatus::Completed], true) ? (clone $createdAt)->addHours(30) : null,
                    'cancelled_at' => $status === OrderStatus::Cancelled ? (clone $createdAt)->addHours(1) : null,
                ]
            );

            // Force realistic historical timestamps for 14-day analytics chart
            $order->created_at = $createdAt;
            $order->updated_at = (clone $createdAt)->addHours(2);
            $order->save();

            // Items
            OrderItem::query()->where('order_id', $order->id)->delete();
            foreach ($preparedItems as $pItem) {
                /** @var Product $prod */
                $prod = $pItem['product'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $prod->id,
                    'sku_snapshot' => $prod->elecweb_sku,
                    'mpn_snapshot' => $prod->mpn,
                    'product_name_snapshot' => $prod->name,
                    'packaging_type_snapshot' => $prod->packaging_type,
                    'quantity' => $pItem['quantity'],
                    'unit_price_snapshot' => $pItem['unit_price'],
                    'tier_min_qty_snapshot' => $pItem['tier_min_qty'],
                    'vat_rate_snapshot' => '0.1000',
                    'vat_amount_snapshot' => $pItem['vat_amount'],
                    'line_subtotal' => $pItem['line_subtotal'],
                    'line_total' => $pItem['line_total'],
                    'bin_location_snapshot' => $prod->inventoryBalance?->bin_location,
                ]);
            }

            // Payment record
            $gwTx = 'TX-'.$code;
            Payment::updateOrCreate(
                ['gateway' => $payMethod, 'gateway_transaction_id' => $gwTx],
                [
                    'order_id' => $order->id,
                    'status' => $payStatus === 'paid' ? PaymentStatus::Succeeded : ($status === OrderStatus::Cancelled ? PaymentStatus::Cancelled : PaymentStatus::PendingVerification),
                    'amount' => number_format($grandTotal, 2, '.', ''),
                    'currency' => 'VND',
                    'transfer_reference' => $code,
                    'signature_verified' => $payStatus === 'paid',
                    'is_mock' => true,
                    'paid_at' => $payStatus === 'paid' ? (clone $createdAt)->addMinutes(12) : null,
                ]
            );

            // Coupon usage
            if ($coupon !== null && $discount > 0 && $status !== OrderStatus::Cancelled) {
                CouponUsage::updateOrCreate(
                    ['coupon_id' => $coupon->id, 'order_id' => $order->id],
                    [
                        'user_id' => $user->id,
                        'discount_applied' => number_format($discount, 2, '.', ''),
                        'used_at' => $createdAt,
                    ]
                );
            }

            // PO credit transaction for approved PO orders
            if ($payMethod === 'po_credit' && $payStatus === 'paid') {
                $creditAccount = CreditAccount::query()->where('user_id', $user->id)->first();
                if ($creditAccount !== null) {
                    $txExists = PoCreditTransaction::query()->where('order_id', $order->id)->exists();
                    if (! $txExists) {
                        PoCreditTransaction::create([
                            'credit_account_id' => $creditAccount->id,
                            'order_id' => $order->id,
                            'transaction_type' => 'charge',
                            'amount' => number_format($grandTotal, 2, '.', ''),
                            'balance_after' => (string) $creditAccount->credit_used,
                            'actor_id' => $admin?->id,
                            'notes' => "Ghi nợ PO đơn {$code}",
                            'created_at' => $createdAt,
                        ]);
                    }
                }
            }

            // Status history
            if (! OrderStatusHistory::query()->where('order_id', $order->id)->exists()) {
                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => OrderStatus::PendingConfirmation->value,
                    'to_status' => $status->value,
                    'from_payment_status' => 'unpaid',
                    'to_payment_status' => $payStatus,
                    'changed_by' => $admin?->id,
                    'actor_type' => 'admin',
                    'reason' => 'Khởi tạo luồng đơn hàng mẫu ElecWeb HUIT',
                    'created_at' => $createdAt,
                ]);
            }

            $orders[] = $order;
        }

        // Sync coupon usage counts
        foreach ($coupons as $coupon) {
            $usedCount = CouponUsage::query()->where('coupon_id', $coupon->id)->count();
            $coupon->forceFill(['used_count' => $usedCount])->save();
        }

        return $orders;
    }

    /**
     * Adjust 6 hot SKUs below their low_stock_threshold so the Dashboard low-stock alert queue is live.
     *
     * @param  \Illuminate\Support\Collection<string, Product>  $productsBySku
     */
    private function seedLowStockAlerts($productsBySku, ?User $admin): void
    {
        $lowTargets = [
            'EW-MCU-STM32F407VGT6' => ['on_hand' => 14, 'reserved' => 6, 'threshold' => 25],
            'EW-KIT-ESP32-S3-DEVKITC-1' => ['on_hand' => 9, 'reserved' => 4, 'threshold' => 15],
            'EW-SNS-VL53L0XCXV0DH' => ['on_hand' => 11, 'reserved' => 3, 'threshold' => 20],
            'EW-PWR-LRS-150-24' => ['on_hand' => 7, 'reserved' => 2, 'threshold' => 10],
            'EW-TLS-STLINK-V3MINIE' => ['on_hand' => 5, 'reserved' => 1, 'threshold' => 10],
            'EW-TLS-USB2ANY' => ['on_hand' => 3, 'reserved' => 1, 'threshold' => 6],
        ];

        foreach ($lowTargets as $sku => $cfg) {
            $product = $productsBySku->get($sku);
            if ($product === null) {
                continue;
            }
            $balance = InventoryBalance::query()->where('product_id', $product->id)->first();
            if ($balance === null) {
                continue;
            }

            $before = (int) $balance->on_hand;
            $balance->forceFill([
                'on_hand' => $cfg['on_hand'],
                'reserved' => $cfg['reserved'],
                'low_stock_threshold' => $cfg['threshold'],
                'last_counted_at' => now()->subHours(4),
            ])->save();

            $guardKey = 'demo-low-stock-'.$sku;
            if (! StockLedger::query()->where('idempotency_guard_key', $guardKey)->exists()) {
                StockLedger::create([
                    'product_id' => $product->id,
                    'movement_type' => StockMovementType::Dispatch,
                    'quantity_delta' => -max(1, abs($before - $cfg['on_hand'])),
                    'reserved_delta' => $cfg['reserved'],
                    'on_hand_after' => $cfg['on_hand'],
                    'reserved_after' => $cfg['reserved'],
                    'reference_type' => 'demo_activity',
                    'reference_id' => $product->id,
                    'actor_id' => $admin?->id,
                    'idempotency_guard_key' => $guardKey,
                    'notes' => "Xuất kho phục vụ đơn B2B & Lab HUIT — cảnh báo tồn thấp ({$sku})",
                    'created_at' => now()->subHours(5),
                ]);
            }
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  \Illuminate\Support\Collection<string, Product>  $productsBySku
     */
    private function seedRfqs(array $users, $productsBySku, ?User $admin): void
    {
        $rfqSpecs = [
            ['RFQ-202612-001', 'b2b_saigon', RfqStatus::Submitted, 'Công ty TNHH Tự động hóa Sài Gòn', 'Cần báo giá lô 200 bộ nguồn Mean Well & 500 rơ-le Omron cho dự án tủ điện Q1/2027.', null, [['EW-PWR-LRS-150-24', 80, '410000.0000', null], ['EW-RLY-G5LE-14-DC5', 500, '15500.0000', null]]],
            ['RFQ-202612-002', 'b2b_iotvn', RfqStatus::Submitted, 'Công ty Cổ phần Giải pháp IoT Việt Nam', 'Báo giá số lượng lớn module ESP32-C6 và cảm biến TMP117 kèm CO/CQ.', null, [['EW-IOT-ESP32-C6-WROOM-1', 300, '92000.0000', null], ['EW-SNS-TMP117AIDRVR', 150, '105000.0000', null]]],
            ['RFQ-202612-003', 'gv_hung', RfqStatus::UnderReview, 'Lab Nghiên cứu Robotics & Tự động hóa HUIT', 'Đề nghị báo giá gói trang bị kit thực hành STM32 cho 40 bàn lab học kỳ mới.', null, [['EW-KIT-NUCLEO-F446RE', 40, '390000.0000', null], ['EW-TLS-STLINK-V3MINIE', 20, '260000.0000', null]]],
            ['RFQ-202612-004', 'b2b_medtech_pending', RfqStatus::Quoted, 'Công ty TNHH Thiết bị Y tế Phương Nam', 'Cần cảm biến nhiệt độ độ chính xác cao ±0.1°C xuất VAT.', '31200000.00', [['EW-SNS-TMP117AIDRVR', 200, '105000.0000', '108000.0000'], ['EW-MCU-STM32F407VGT6', 60, '155000.0000', '160000.0000']]],
            ['RFQ-202612-005', 'b2b_saigon', RfqStatus::Accepted, 'Công ty TNHH Tự động hóa Sài Gòn', 'Chốt báo giá bộ chuyển đổi DC-DC DIN-Rail 30W.', '18900000.00', [['EW-PWR-DDR-30G-5', 45, '410000.0000', '420000.0000']]],
        ];

        foreach ($rfqSpecs as [$code, $userKey, $status, $org, $notes, $quotedTotal, $items]) {
            $u = $users[$userKey] ?? null;
            if ($u === null) {
                continue;
            }

            $rfq = Rfq::updateOrCreate(
                ['rfq_code' => $code],
                [
                    'user_id' => $u->id,
                    'status' => $status,
                    'currency' => 'VND',
                    'company_or_lab_name' => $org,
                    'contact_email' => $u->email,
                    'contact_phone' => $u->phone,
                    'customer_notes' => $notes,
                    'admin_notes' => $quotedTotal !== null ? 'Đã áp mức chiết khấu theo bậc số lượng B2B, giao hàng trong 3 ngày làm việc.' : null,
                    'quoted_total' => $quotedTotal,
                    'valid_until' => now()->addDays(14),
                    'quoted_by' => $quotedTotal !== null ? $admin?->id : null,
                    'quoted_at' => $quotedTotal !== null ? now()->subDays(1) : null,
                ]
            );

            RfqItem::query()->where('rfq_id', $rfq->id)->delete();
            foreach ($items as [$sku, $qty, $targetPrice, $quotedPrice]) {
                $prod = $productsBySku->get($sku);
                if ($prod === null) {
                    continue;
                }
                RfqItem::create([
                    'rfq_id' => $rfq->id,
                    'product_id' => $prod->id,
                    'requested_mpn' => $prod->mpn,
                    'requested_qty' => $qty,
                    'target_unit_price' => $targetPrice,
                    'quoted_unit_price' => $quotedPrice,
                    'lead_time_days' => 3,
                ]);
            }
        }
    }

    /**
     * @param  list<Order>  $orders
     */
    private function seedRmas(array $orders, ?User $admin): void
    {
        $deliveredOrders = array_values(array_filter(
            $orders,
            static fn (Order $o): bool => in_array(
                $o->status instanceof OrderStatus ? $o->status : OrderStatus::from((string) $o->status),
                [OrderStatus::Completed, OrderStatus::Delivered],
                true
            )
        ));

        $rmaSpecs = [
            ['RMA-202612-001', 0, RmaStatus::Submitted, 'damaged_in_transit', 'Hộp giao hàng bị móp góc, nghi ngờ cong chân 1 chip LQFP-100.', null, null],
            ['RMA-202612-002', 2, RmaStatus::UnderReview, 'defective_doa', '1 module cảm biến dòng INA219 không phản hồi địa chỉ I2C 0x40 khi cấp nguồn 3.3V.', null, null],
            ['RMA-202612-003', 4, RmaStatus::ApprovedAwaitingReturn, 'wrong_item', 'Đặt nhầm số lượng đầu nối USB-C, yêu cầu đổi sang mã khác (còn nguyên túi ESD).', null, null],
            ['RMA-202612-004', 6, RmaStatus::ResolvedReplaced, 'defective_doa', 'Rơ-le bán dẫn G3MB-202P lỗi kích tải AC, đã đổi mới 1-1 cho khách.', 'replace', '0.00'],
        ];

        foreach ($rmaSpecs as [$code, $orderIdx, $status, $reason, $desc, $resolution, $refund]) {
            $order = $deliveredOrders[$orderIdx] ?? null;
            if ($order === null) {
                continue;
            }
            $firstItem = OrderItem::query()->where('order_id', $order->id)->first();
            if ($firstItem === null) {
                continue;
            }

            $rma = Rma::updateOrCreate(
                ['rma_code' => $code],
                [
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'status' => $status,
                    'reason_category' => $reason,
                    'description' => $desc,
                    'resolution_type' => $resolution,
                    'refund_amount' => $refund,
                    'restocked' => $status === RmaStatus::ResolvedReplaced,
                    'reviewed_by' => $status !== RmaStatus::Submitted ? $admin?->id : null,
                    'reviewed_at' => $status !== RmaStatus::Submitted ? now()->subDays(1) : null,
                    'resolved_at' => $status === RmaStatus::ResolvedReplaced ? now()->subHours(6) : null,
                    'admin_notes' => $status === RmaStatus::ResolvedReplaced ? 'Đã kiểm tra lỗi kỹ thuật và xuất đổi mới cho khách.' : null,
                ]
            );

            RmaItem::query()->where('rma_id', $rma->id)->delete();
            RmaItem::create([
                'rma_id' => $rma->id,
                'order_item_id' => $firstItem->id,
                'product_id' => $firstItem->product_id,
                'quantity' => 1,
                'condition_status' => $status === RmaStatus::ResolvedReplaced ? 'defective' : 'unopened_esd',
                'restockable' => false,
            ]);
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  \Illuminate\Support\Collection<string, Product>  $productsBySku
     */
    private function seedBomsAndWatchlists(array $users, $productsBySku): void
    {
        $bomSpecs = [
            ['user' => 'sv_an', 'name' => 'Đồ án Xe tự hành AGV STM32F407', 'mult' => 2, 'skus' => ['EW-MCU-STM32F407VGT6', 'EW-IC-LM2596S-5.0', 'EW-SNS-VL53L0XCXV0DH', 'EW-RES-CRCW060310K0FKEA', 'EW-CAP-GRM188R71H104KA93D']],
            ['user' => 'gv_hung', 'name' => 'Trạm quan trắc môi trường AIoT ESP32-S3', 'mult' => 5, 'skus' => ['EW-KIT-ESP32-S3-DEVKITC-1', 'EW-SNS-TMP117AIDRVR', 'EW-SNS-INA219AIDCNR', 'EW-CON-282836-2']],
            ['user' => 'b2b_saigon', 'name' => 'BOM Tủ điều khiển PLC 24VDC công nghiệp', 'mult' => 10, 'skus' => ['EW-PWR-LRS-150-24', 'EW-PWR-HDR-60-24', 'EW-PWR-DDR-30G-5', 'EW-RLY-G5LE-14-DC5', 'EW-RLY-G3MB-202P-DC5']],
            ['user' => 'ind_duy', 'name' => 'Board Smart Home ESP32-C6 Matter/Thread', 'mult' => 4, 'skus' => ['EW-IOT-ESP32-C6-WROOM-1', 'EW-CON-2305018-2', 'EW-SWT-B3F-1000', 'EW-CAP-GRM21BR61E106KA73L']],
        ];

        foreach ($bomSpecs as $spec) {
            $u = $users[$spec['user']] ?? null;
            if ($u === null) {
                continue;
            }
            $est = 0.0;
            foreach ($spec['skus'] as $sku) {
                $p = $productsBySku->get($sku);
                if ($p !== null) {
                    $est += (float) $p->base_price * $spec['mult'];
                }
            }

            $bom = Bom::updateOrCreate(
                ['user_id' => $u->id, 'name' => $spec['name']],
                [
                    'description' => 'Danh sách linh kiện BOM mẫu đã khớp tự động với kho ElecWeb HUIT.',
                    'board_multiplier' => $spec['mult'],
                    'is_public_readonly' => false,
                    'estimated_total' => number_format($est, 2, '.', ''),
                    'last_matched_at' => now()->subDays(2),
                ]
            );

            BomItem::query()->where('bom_id', $bom->id)->delete();
            foreach ($spec['skus'] as $lineIdx => $sku) {
                $p = $productsBySku->get($sku);
                if ($p === null) {
                    continue;
                }
                BomItem::create([
                    'bom_id' => $bom->id,
                    'line_number' => $lineIdx + 1,
                    'raw_mpn' => $p->mpn,
                    'raw_description' => $p->name,
                    'designator' => 'U'.($lineIdx + 1),
                    'quantity_per_board' => 1,
                    'matched_product_id' => $p->id,
                    'match_status' => 'exact',
                    'unit_price_cached' => (string) $p->base_price,
                ]);
            }
        }

        $watchPairs = [
            ['sv_an', 'EW-MCU-STM32F407VGT6'],
            ['sv_an', 'EW-TLS-STLINK-V3MINIE'],
            ['sv_linh', 'EW-KIT-ESP32-S3-DEVKITC-1'],
            ['sv_linh', 'EW-SNS-VL53L0XCXV0DH'],
            ['gv_hung', 'EW-KIT-NUCLEO-F446RE'],
            ['gv_hung', 'EW-TLS-USB2ANY'],
            ['b2b_saigon', 'EW-PWR-LRS-150-24'],
            ['b2b_saigon', 'EW-PWR-HDR-60-24'],
            ['b2b_iotvn', 'EW-IOT-ESP32-C6-WROOM-1'],
            ['b2b_iotvn', 'EW-SNS-TMP117AIDRVR'],
            ['ind_duy', 'EW-MOS-IRLZ44NPBF'],
            ['ind_nam', 'EW-IOT-ESP32-WROOM-32E'],
        ];

        foreach ($watchPairs as [$userKey, $sku]) {
            $u = $users[$userKey] ?? null;
            $p = $productsBySku->get($sku);
            if ($u === null || $p === null) {
                continue;
            }
            Watchlist::updateOrCreate(
                ['user_id' => $u->id, 'product_id' => $p->id],
                [
                    'notify_on_restock' => true,
                    'target_price' => number_format(((float) $p->base_price) * 0.92, 4, '.', ''),
                ]
            );
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  list<Order>  $orders
     */
    private function seedSupportTicketsAndAuditLogs(array $users, array $orders, ?User $admin): void
    {
        $tickets = [
            ['SUP-202612-001', 'sv_an', 'part_replacement', 'STM32F407VGT6', 'Cần tư vấn chip tương đương pin-to-pin STM32F407VGT6 cho mạch điều khiển PID.', 'open'],
            ['SUP-202612-002', 'b2b_saigon', 'vat_b2b', 'LRS-150-24', 'Yêu cầu xuất hóa đơn VAT điện tử gộp cho 2 đơn PO trong tuần.', 'in_progress'],
            ['SUP-202612-003', 'gv_hung', 'huit_lab', 'NUCLEO-F446RE', 'Đăng ký nhận 40 bộ kit thực hành tại quầy linh kiện cơ sở HUIT.', 'open'],
            ['SUP-202612-004', 'ind_duy', 'bom_order', 'ESP32-C6-WROOM-1', 'Hỏi thời gian giao hàng lô 100 module ESP32-C6 kèm đóng gói chống ẩm.', 'resolved'],
            ['SUP-202612-005', 'sv_linh', 'esd_rma', 'VL53L0XCXV0DH/1', 'Hỏi quy trình bảo hành cảm biến ToF VL53L0X.', 'open'],
        ];

        foreach ($tickets as [$code, $userKey, $topic, $mpn, $msg, $status]) {
            $u = $users[$userKey] ?? null;
            if ($u === null) {
                continue;
            }
            DB::table('support_tickets')->updateOrInsert(
                ['ticket_code' => $code],
                [
                    'user_id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'topic' => $topic,
                    'related_mpn' => $mpn,
                    'subject' => "[{$topic}] Hỗ trợ linh kiện {$mpn}",
                    'message' => $msg,
                    'status' => $status,
                    'assigned_to' => $users['staff_cskh']->id ?? $admin?->id,
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subHours(6),
                ]
            );
        }

        // Audit Logs for /admin/audit-logs
        $auditEntries = [
            ['orders', 'order.status_updated', Order::class, $orders[0]->id ?? 1, ['status' => 'shipped'], ['status' => 'completed'], 1],
            ['orders', 'order.po_approved', Order::class, $orders[5]->id ?? 2, ['status' => 'pending_po_approval'], ['status' => 'confirmed'], 3],
            ['inventory', 'inventory.receipt_created', Product::class, 1, null, ['receipt_number' => 'RCV-INIT-202612', 'items' => 27], 5],
            ['products', 'product.images_synced_cloudinary', Product::class, 1, null, ['provider' => 'cloudinary', 'count' => 27], 6],
            ['customers', 'verification.approved', UserVerification::class, 1, ['status' => 'pending'], ['status' => 'approved'], 8],
            ['customers', 'credit_account.updated', CreditAccount::class, 1, ['credit_limit' => '0'], ['credit_limit' => '150000000.00'], 10],
            ['quotes', 'rfq.quoted', Rfq::class, 4, ['status' => 'under_review'], ['status' => 'quoted', 'quoted_total' => '31200000.00'], 12],
            ['rma', 'rma.resolved', Rma::class, 4, ['status' => 'inspected'], ['status' => 'resolved_replaced'], 16],
            ['promotions', 'coupon.created', Coupon::class, 3, null, ['code' => 'B2BTECH15', 'discount_value' => '15.00'], 20],
            ['roles', 'staff.roles_assigned', User::class, $users['staff_kho']->id ?? 2, ['roles' => []], ['roles' => ['catalog_inventory_manager']], 24],
            ['cms', 'cms.published', CmsContent::class, 3, ['status' => 'draft'], ['status' => 'published'], 30],
            ['settings', 'settings.updated', 'system_settings', null, ['media_driver' => 'database'], ['media_driver' => 'cloudinary'], 36],
        ];

        foreach ($auditEntries as $idx => [$module, $action, $type, $audId, $old, $new, $hoursAgo]) {
            $reqId = 'demo-audit-'.str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
            if (AuditLog::query()->where('request_id', $reqId)->exists()) {
                continue;
            }
            AuditLog::create([
                'actor_id' => $admin?->id,
                'actor_email' => $admin?->email ?? 'admin@elecweb.huit.vn',
                'action' => $action,
                'module' => $module,
                'auditable_type' => $type,
                'auditable_id' => $audId,
                'old_values_json' => $old,
                'new_values_json' => $new,
                'ip_address' => '113.161.72.18',
                'user_agent' => 'ElecWeb HUIT Backoffice Console',
                'request_id' => $reqId,
                'created_at' => Carbon::now()->subHours($hoursAgo),
            ]);
        }
    }
}
