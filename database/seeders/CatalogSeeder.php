<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\InventoryReceipt;
use App\Models\InventoryReceiptItem;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductCrossReference;
use App\Models\ProductDocument;
use App\Models\ProductPriceTier;
use App\Models\StockLedger;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    /**
     * Authoritative Cloudinary transparent PNG product images (background-removed, synced via `products:sync-cloudinary`).
     *
     * @var array<string, string>
     */
    private const PRODUCT_CLOUDINARY_IMAGES = [
        'EW-MCU-STM32F407VGT6' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990584/elecweb-huit/products/stm32f407vgt6-d797d555.png',
        'EW-MCU-STM32F103C8T6' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990589/elecweb-huit/products/stm32f103c8t6-5a82a148.png',
        'EW-IC-LM2596S-5.0' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990592/elecweb-huit/products/lm2596s-50nopb-6d3441d5.png',
        'EW-MOS-IRLZ44NPBF' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990597/elecweb-huit/products/irlz44npbf-91612d1b.png',
        'EW-RES-CRCW060310K0FKEA' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990602/elecweb-huit/products/crcw060310k0fkea-813ddf15.png',
        'EW-RES-CRCW08051K00FKEA' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990610/elecweb-huit/products/crcw08051k00fkea-cea6cbe5.png',
        'EW-CAP-GRM188R71H104KA93D' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990615/elecweb-huit/products/grm188r71h104ka93d-7b8c6947.png',
        'EW-CAP-GRM21BR61E106KA73L' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990620/elecweb-huit/products/grm21br61e106ka73l-7b8c6947.png',
        'EW-SNS-TMP117AIDRVR' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990625/elecweb-huit/products/tmp117aidrvr-694935e9.png',
        'EW-SNS-INA219AIDCNR' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990627/elecweb-huit/products/ina219aidcnr-f842bf66.png',
        'EW-SNS-VL53L0XCXV0DH' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990629/elecweb-huit/products/vl53l0xcxv0dh1-54f9dc78.png',
        'EW-CON-282836-2' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990631/elecweb-huit/products/282836-2-bdc1d6d0.png',
        'EW-CON-2305018-2' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990635/elecweb-huit/products/2305018-2-7a467ab7.png',
        'EW-CON-5-146280-4' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990636/elecweb-huit/products/5-146280-4-02ab20b1.png',
        'EW-RLY-G5LE-14-DC5' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990640/elecweb-huit/products/g5le-14-dc5-68656403.png',
        'EW-RLY-G3MB-202P-DC5' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990643/elecweb-huit/products/g3mb-202p-dc5-47a8b76f.png',
        'EW-SWT-B3F-1000' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990645/elecweb-huit/products/b3f-1000-abf48782.png',
        'EW-PWR-LRS-150-24' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990650/elecweb-huit/products/lrs-150-24-bea653ef.png',
        'EW-PWR-HDR-60-24' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990654/elecweb-huit/products/hdr-60-24-7793a9ce.png',
        'EW-PWR-DDR-30G-5' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990658/elecweb-huit/products/ddr-30g-5-d8c31aba.png',
        'EW-KIT-NUCLEO-F446RE' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990666/elecweb-huit/products/nucleo-f446re-88e8bc02.png',
        'EW-KIT-ESP32-S3-DEVKITC-1' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990671/elecweb-huit/products/esp32-s3-devkitc-1-n8r8-8b4331ad.png',
        'EW-IOT-ESP32-WROOM-32E' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990675/elecweb-huit/products/esp32-wroom-32e-n4-1df930e9.png',
        'EW-IOT-ESP32-C6-WROOM-1' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990678/elecweb-huit/products/esp32-c6-wroom-1-n4-2fdc5d70.png',
        'EW-TLS-STLINK-V3MINIE' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990680/elecweb-huit/products/stlink-v3minie-26b6d7ac.png',
        'EW-TLS-ESD-MAT-6040' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990685/elecweb-huit/products/ew-esd-mat-6040-e6c18735.png',
        'EW-TLS-USB2ANY' => 'https://res.cloudinary.com/dezmwbvms/image/upload/v1796990687/elecweb-huit/products/usb2any-710af419.png',
    ];

    public function run(): void
    {
        $categories = $this->seedCategories();
        $brands = $this->seedBrands();
        $attributes = $this->seedAttributes($categories);
        $supplier = $this->seedSuppliers();
        $this->seedProducts($categories, $brands, $attributes, $supplier);
    }

    /**
     * @return array<string, Category>
     */
    private function seedCategories(): array
    {
        $roots = [
            'semiconductors-mcu' => [
                'code' => 'CAT-MCU',
                'name' => 'Bán dẫn & MCU',
                'icon_name' => 'cpu',
                'description' => 'Vi điều khiển ARM/ESP32, MOSFET, transistor, IC nguồn và khuếch đại thuật toán.',
                'children' => [
                    'microcontrollers' => ['code' => 'CAT-MCU-CORE', 'name' => 'Vi điều khiển (MCU)'],
                    'power-ic-mosfet' => ['code' => 'CAT-MCU-PWR', 'name' => 'IC Nguồn & MOSFET'],
                ],
            ],
            'passive-components' => [
                'code' => 'CAT-PASSIVE',
                'name' => 'Linh kiện thụ động',
                'icon_name' => 'resistor',
                'description' => 'Điện trở chính xác, tụ điện MLCC/nhôm điện phân, cuộn cảm công suất.',
                'children' => [
                    'resistors' => ['code' => 'CAT-PAS-RES', 'name' => 'Điện trở SMD & Cắm'],
                    'capacitors' => ['code' => 'CAT-PAS-CAP', 'name' => 'Tụ điện MLCC & Tụ hóa'],
                ],
            ],
            'sensors' => [
                'code' => 'CAT-SENSOR',
                'name' => 'Cảm biến',
                'icon_name' => 'activity',
                'description' => 'Cảm biến môi trường, dòng điện, khoảng cách, IMU cho IoT và tự động hóa.',
                'children' => [
                    'env-sensors' => ['code' => 'CAT-SNS-ENV', 'name' => 'Cảm biến Nhiệt độ & Áp suất'],
                    'current-motion-sensors' => ['code' => 'CAT-SNS-CUR', 'name' => 'Cảm biến Dòng & Chuyển động'],
                ],
            ],
            'connectors-cables' => [
                'code' => 'CAT-CONN',
                'name' => 'Đầu nối & Cáp',
                'icon_name' => 'plug',
                'description' => 'Header chuẩn 2.54mm, domino Terminal Block, đầu nối USB-C và công nghiệp.',
                'children' => [
                    'terminal-headers' => ['code' => 'CAT-CON-TRM', 'name' => 'Terminal Block & Header'],
                    'usb-industrial-connectors' => ['code' => 'CAT-CON-USB', 'name' => 'Đầu nối USB-C & Công nghiệp'],
                ],
            ],
            'electromechanical-relays' => [
                'code' => 'CAT-RELAY',
                'name' => 'Cơ điện & Rơ-le',
                'icon_name' => 'toggle-right',
                'description' => 'Rơ-le điện từ, rơ-le bán dẫn SSR, công tắc hành trình và nút nhấn công nghiệp.',
                'children' => [
                    'relays' => ['code' => 'CAT-ELM-RLY', 'name' => 'Rơ-le Điện từ & SSR'],
                    'switches' => ['code' => 'CAT-ELM-SWT', 'name' => 'Công tắc & Nút nhấn'],
                ],
            ],
            'power-supplies' => [
                'code' => 'CAT-POWER',
                'name' => 'Nguồn & Quản lý năng lượng',
                'icon_name' => 'zap',
                'description' => 'Bộ nguồn tổ ong, nguồn DIN-Rail Mean Well và bộ chuyển đổi DC-DC cách ly.',
                'children' => [
                    'ac-dc-supplies' => ['code' => 'CAT-PWR-ACDC', 'name' => 'Nguồn AC-DC & DIN-Rail'],
                    'dc-dc-converters' => ['code' => 'CAT-PWR-DCDC', 'name' => 'Bộ chuyển đổi DC-DC'],
                ],
            ],
            'dev-kits-iot' => [
                'code' => 'CAT-DEVKIT',
                'name' => 'Kit phát triển & IoT',
                'icon_name' => 'circuit-board',
                'description' => 'Kit thực hành STM32 Nucleo, ESP32-S3 DevKit và module truyền thông IoT cho SV HUIT.',
                'children' => [
                    'mcu-dev-boards' => ['code' => 'CAT-KIT-MCU', 'name' => 'Board phát triển MCU'],
                    'wireless-iot-modules' => ['code' => 'CAT-KIT-IOT', 'name' => 'Module Wi-Fi / BLE / IoT'],
                ],
            ],
            'tools-test-equipment' => [
                'code' => 'CAT-TOOLS',
                'name' => 'Dụng cụ hàn & Đo kiểm',
                'icon_name' => 'wrench',
                'description' => 'Trạm hàn điều chỉnh nhiệt, phụ kiện chống tĩnh điện ESD và thiết bị đo kiểm.',
                'children' => [
                    'soldering-esd' => ['code' => 'CAT-TLS-ESD', 'name' => 'Hàn & Chống tĩnh điện ESD'],
                    'test-measurement' => ['code' => 'CAT-TLS-TST', 'name' => 'Thiết bị Đo kiểm'],
                ],
            ],
        ];

        $map = [];
        $sortOrder = 1;

        foreach ($roots as $slug => $data) {
            $root = Category::updateOrCreate(
                ['slug' => $slug],
                [
                    'parent_id' => null,
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'icon_name' => $data['icon_name'],
                    'level' => 0,
                    'sort_order' => $sortOrder++,
                    'is_active' => true,
                    'meta_title' => "{$data['name']} | ElecWeb HUIT",
                    'meta_description' => $data['description'],
                ]
            );
            $map[$slug] = $root;

            $childSort = 1;
            foreach ($data['children'] as $childSlug => $childData) {
                $child = Category::updateOrCreate(
                    ['slug' => $childSlug],
                    [
                        'parent_id' => $root->id,
                        'code' => $childData['code'],
                        'name' => $childData['name'],
                        'description' => "{$childData['name']} thuộc nhóm {$data['name']}.",
                        'level' => 1,
                        'sort_order' => $childSort++,
                        'is_active' => true,
                        'meta_title' => "{$childData['name']} | ElecWeb HUIT",
                    ]
                );
                $map[$childSlug] = $child;
            }
        }

        return $map;
    }

    /**
     * @return array<string, Brand>
     */
    private function seedBrands(): array
    {
        $definitions = [
            ['code' => 'STM', 'slug' => 'stmicroelectronics', 'name' => 'STMicroelectronics', 'country' => 'Switzerland', 'website_url' => 'https://www.st.com', 'is_featured' => true],
            ['code' => 'TI', 'slug' => 'texas-instruments', 'name' => 'Texas Instruments', 'country' => 'USA', 'website_url' => 'https://www.ti.com', 'is_featured' => true],
            ['code' => 'ESP', 'slug' => 'espressif', 'name' => 'Espressif Systems', 'country' => 'China', 'website_url' => 'https://www.espressif.com', 'is_featured' => true],
            ['code' => 'MUR', 'slug' => 'murata', 'name' => 'Murata Electronics', 'country' => 'Japan', 'website_url' => 'https://www.murata.com', 'is_featured' => true],
            ['code' => 'VSH', 'slug' => 'vishay', 'name' => 'Vishay', 'country' => 'USA', 'website_url' => 'https://www.vishay.com', 'is_featured' => true],
            ['code' => 'OMR', 'slug' => 'omron', 'name' => 'Omron Electronic Components', 'country' => 'Japan', 'website_url' => 'https://components.omron.com', 'is_featured' => true],
            ['code' => 'TEC', 'slug' => 'te-connectivity', 'name' => 'TE Connectivity', 'country' => 'Switzerland', 'website_url' => 'https://www.te.com', 'is_featured' => true],
            ['code' => 'MWL', 'slug' => 'mean-well', 'name' => 'Mean Well', 'country' => 'Taiwan', 'website_url' => 'https://www.meanwell.com', 'is_featured' => true],
        ];

        $map = [];
        foreach ($definitions as $idx => $brand) {
            $map[$brand['slug']] = Brand::updateOrCreate(
                ['slug' => $brand['slug']],
                [
                    'code' => $brand['code'],
                    'name' => $brand['name'],
                    'country' => $brand['country'],
                    'website_url' => $brand['website_url'],
                    'description' => "Nhà sản xuất linh kiện điện tử chính hãng {$brand['name']}.",
                    'is_featured' => $brand['is_featured'],
                    'is_active' => true,
                    'sort_order' => $idx + 1,
                ]
            );
        }

        return $map;
    }

    /**
     * @param  array<string, Category>  $categories
     * @return array<string, Attribute>
     */
    private function seedAttributes(array $categories): array
    {
        $definitions = [
            ['code' => 'supply_voltage', 'name' => 'Điện áp định mức', 'unit' => 'V', 'base_unit' => 'V', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 1],
            ['code' => 'current_rating', 'name' => 'Dòng điện định mức', 'unit' => 'A', 'base_unit' => 'A', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 2],
            ['code' => 'power_rating', 'name' => 'Công suất định mức', 'unit' => 'W', 'base_unit' => 'W', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 3],
            ['code' => 'operating_temp_max', 'name' => 'Nhiệt độ hoạt động tối đa', 'unit' => '°C', 'base_unit' => 'C', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 4],
            ['code' => 'resistance', 'name' => 'Giá trị điện trở', 'unit' => 'Ω', 'base_unit' => 'ohm', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 5],
            ['code' => 'capacitance', 'name' => 'Điện dung', 'unit' => 'F', 'base_unit' => 'F', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 6],
            ['code' => 'clock_frequency', 'name' => 'Tần số xung nhịp', 'unit' => 'MHz', 'base_unit' => 'Hz', 'data_type' => 'numeric', 'filter_type' => 'range', 'is_sortable' => true, 'sort_order' => 7],
            ['code' => 'tolerance', 'name' => 'Sai số', 'unit' => '%', 'base_unit' => '%', 'data_type' => 'numeric', 'filter_type' => 'multi_select', 'is_sortable' => true, 'sort_order' => 8],
            ['code' => 'package_case', 'name' => 'Kiểu chân / Package', 'unit' => null, 'base_unit' => null, 'data_type' => 'string', 'filter_type' => 'multi_select', 'is_sortable' => false, 'sort_order' => 9],
            ['code' => 'mounting_type', 'name' => 'Kiểu lắp đặt', 'unit' => null, 'base_unit' => null, 'data_type' => 'string', 'filter_type' => 'multi_select', 'is_sortable' => false, 'sort_order' => 10],
        ];

        $attrMap = [];
        foreach ($definitions as $def) {
            $attrMap[$def['code']] = Attribute::updateOrCreate(
                ['code' => $def['code']],
                $def
            );
        }

        // Attach parametric schema per category so every category has >= 3 numeric filterable attributes
        $categoryBindings = [
            'microcontrollers' => ['supply_voltage', 'clock_frequency', 'operating_temp_max', 'current_rating', 'package_case', 'mounting_type'],
            'power-ic-mosfet' => ['supply_voltage', 'current_rating', 'power_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'resistors' => ['resistance', 'power_rating', 'tolerance', 'operating_temp_max', 'package_case', 'mounting_type'],
            'capacitors' => ['capacitance', 'supply_voltage', 'tolerance', 'operating_temp_max', 'package_case', 'mounting_type'],
            'env-sensors' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'current-motion-sensors' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'terminal-headers' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'usb-industrial-connectors' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'relays' => ['supply_voltage', 'current_rating', 'power_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'switches' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'ac-dc-supplies' => ['supply_voltage', 'current_rating', 'power_rating', 'operating_temp_max', 'mounting_type'],
            'dc-dc-converters' => ['supply_voltage', 'current_rating', 'power_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'mcu-dev-boards' => ['supply_voltage', 'clock_frequency', 'current_rating', 'operating_temp_max', 'package_case'],
            'wireless-iot-modules' => ['supply_voltage', 'clock_frequency', 'current_rating', 'operating_temp_max', 'package_case', 'mounting_type'],
            'soldering-esd' => ['supply_voltage', 'power_rating', 'operating_temp_max', 'mounting_type'],
            'test-measurement' => ['supply_voltage', 'current_rating', 'operating_temp_max', 'mounting_type'],
        ];

        foreach ($categoryBindings as $catSlug => $attrCodes) {
            if (! isset($categories[$catSlug])) {
                continue;
            }
            $syncData = [];
            foreach ($attrCodes as $order => $code) {
                $syncData[$attrMap[$code]->id] = [
                    'is_filterable' => true,
                    'show_in_table' => $order < 4,
                    'is_required' => $order < 2,
                    'display_order' => $order + 1,
                ];
            }
            $categories[$catSlug]->syncCategoryAttributes($syncData);
        }

        return $attrMap;
    }

    private function seedSuppliers(): Supplier
    {
        return Supplier::updateOrCreate(
            ['code' => 'SUP-ELEC-VN01'],
            [
                'name' => 'Công ty Phân phối Linh kiện Công nghiệp Sài Gòn',
                'tax_code' => '0316890123',
                'contact_name' => 'Phòng Kinh doanh B2B',
                'email' => 'supply@elecweb-huit.local',
                'phone' => '02838161673',
                'address' => '140 Lê Trọng Tấn, Quận Tân Phú, TP. Hồ Chí Minh',
                'lead_time_days' => 5,
                'is_active' => true,
                'notes' => 'Nhà cung cấp chính cho lô hàng khởi tạo kho ElecWeb HUIT.',
            ]
        );
    }

    /**
     * @param  array<string, Category>  $categories
     * @param  array<string, Brand>  $brands
     * @param  array<string, Attribute>  $attributes
     */
    private function seedProducts(array $categories, array $brands, array $attributes, Supplier $supplier): void
    {
        $catalog = [
            // 1. Bán dẫn & MCU (4 items)
            [
                'cat' => 'microcontrollers', 'brand' => 'stmicroelectronics',
                'sku' => 'EW-MCU-STM32F407VGT6', 'mpn' => 'STM32F407VGT6',
                'name' => 'Vi điều khiển ARM Cortex-M4 32-bit STM32F407VGT6 1MB Flash',
                'short' => 'ARM Cortex-M4 168MHz, 1MB Flash, 192KB SRAM, LQFP-100, 1.8V–3.6V',
                'pkg' => 'tray', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => true,
                'tiers' => [[1, '165000.0000'], [10, '152000.0000'], [100, '138000.0000']],
                'stock' => ['on_hand' => 180, 'bin' => 'A1-R01', 'low' => 20],
                'attrs' => [
                    'supply_voltage' => ['3.3 V', '3.300000000000', '3.600000000000', 'V'],
                    'clock_frequency' => ['168 MHz', '168000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.12 A', '0.120000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['LQFP-100', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'microcontrollers', 'brand' => 'stmicroelectronics',
                'sku' => 'EW-MCU-STM32F103C8T6', 'mpn' => 'STM32F103C8T6',
                'name' => 'Vi điều khiển ARM Cortex-M3 32-bit STM32F103C8T6 64KB Flash',
                'short' => 'ARM Cortex-M3 72MHz, 64KB Flash, 20KB SRAM, LQFP-48, 2.0V–3.6V',
                'pkg' => 'tray', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => true,
                'tiers' => [[1, '58000.0000'], [10, '52000.0000'], [100, '46000.0000']],
                'stock' => ['on_hand' => 420, 'bin' => 'A1-R02', 'low' => 30],
                'attrs' => [
                    'supply_voltage' => ['3.3 V', '3.300000000000', '3.600000000000', 'V'],
                    'clock_frequency' => ['72 MHz', '72000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.05 A', '0.050000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['LQFP-48', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'power-ic-mosfet', 'brand' => 'texas-instruments',
                'sku' => 'EW-IC-LM2596S-5.0', 'mpn' => 'LM2596S-5.0/NOPB',
                'name' => 'IC Hạ áp Buck Switching Regulator 5V 3A LM2596S-5.0',
                'short' => 'SIMPLE SWITCHER 4.5V–40V Input, 5.0V 3A Output, TO-263-5',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => false,
                'tiers' => [[1, '42000.0000'], [10, '38000.0000'], [50, '34500.0000']],
                'stock' => ['on_hand' => 250, 'bin' => 'A2-R01', 'low' => 25],
                'attrs' => [
                    'supply_voltage' => ['40 V', '40.000000000000', null, 'V'],
                    'current_rating' => ['3 A', '3.000000000000', null, 'A'],
                    'power_rating' => ['15 W', '15.000000000000', null, 'W'],
                    'operating_temp_max' => ['125 °C', '125.000000000000', null, '°C'],
                    'package_case' => ['TO-263-5', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'power-ic-mosfet', 'brand' => 'vishay',
                'sku' => 'EW-MOS-IRLZ44NPBF', 'mpn' => 'IRLZ44NPBF',
                'name' => 'MOSFET Kênh N Logic-Level 55V 47A IRLZ44NPBF TO-220AB',
                'short' => 'N-Channel Power MOSFET 55V, 47A, Rds(on) 22mΩ, Logic-Level Gate',
                'pkg' => 'tube', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => false,
                'tiers' => [[1, '19500.0000'], [10, '17500.0000'], [100, '15000.0000']],
                'stock' => ['on_hand' => 310, 'bin' => 'A2-R04', 'low' => 30],
                'attrs' => [
                    'supply_voltage' => ['55 V', '55.000000000000', null, 'V'],
                    'current_rating' => ['47 A', '47.000000000000', null, 'A'],
                    'power_rating' => ['110 W', '110.000000000000', null, 'W'],
                    'operating_temp_max' => ['175 °C', '175.000000000000', null, '°C'],
                    'package_case' => ['TO-220AB', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],

            // 2. Linh kiện thụ động (4 items)
            [
                'cat' => 'resistors', 'brand' => 'vishay',
                'sku' => 'EW-RES-CRCW060310K0FKEA', 'mpn' => 'CRCW060310K0FKEA',
                'name' => 'Điện trở dán SMD 0603 10kΩ 1% 0.1W Vishay Dale',
                'short' => 'Thick Film SMD Resistor 10kΩ ±1%, 1/10W (0.1W), 0603, AEC-Q200',
                'pkg' => 'cut_tape', 'moq' => 10, 'mult' => 10, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[10, '250.0000'], [100, '180.0000'], [1000, '110.0000']],
                'stock' => ['on_hand' => 15000, 'bin' => 'B1-R01', 'low' => 500],
                'attrs' => [
                    'resistance' => ['10 kΩ', '10000.000000000000', null, 'Ω'],
                    'power_rating' => ['0.1 W', '0.100000000000', null, 'W'],
                    'tolerance' => ['1 %', '1.000000000000', null, '%'],
                    'operating_temp_max' => ['155 °C', '155.000000000000', null, '°C'],
                    'package_case' => ['0603 (1608)', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'resistors', 'brand' => 'vishay',
                'sku' => 'EW-RES-CRCW08051K00FKEA', 'mpn' => 'CRCW08051K00FKEA',
                'name' => 'Điện trở dán SMD 0805 1kΩ 1% 0.125W Vishay Dale',
                'short' => 'Thick Film SMD Resistor 1kΩ ±1%, 1/8W (0.125W), 0805, RoHS',
                'pkg' => 'cut_tape', 'moq' => 10, 'mult' => 10, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[10, '280.0000'], [100, '200.0000'], [1000, '130.0000']],
                'stock' => ['on_hand' => 12000, 'bin' => 'B1-R02', 'low' => 500],
                'attrs' => [
                    'resistance' => ['1 kΩ', '1000.000000000000', null, 'Ω'],
                    'power_rating' => ['0.125 W', '0.125000000000', null, 'W'],
                    'tolerance' => ['1 %', '1.000000000000', null, '%'],
                    'operating_temp_max' => ['155 °C', '155.000000000000', null, '°C'],
                    'package_case' => ['0805 (2012)', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'capacitors', 'brand' => 'murata',
                'sku' => 'EW-CAP-GRM188R71H104KA93D', 'mpn' => 'GRM188R71H104KA93D',
                'name' => 'Tụ gốm dán MLCC 0603 100nF (0.1µF) 50V X7R ±10% Murata',
                'short' => 'MLCC Ceramic Capacitor 100nF 50V X7R ±10%, 0603, Bypass/Decoupling',
                'pkg' => 'cut_tape', 'moq' => 10, 'mult' => 10, 'esd' => false, 'new' => false, 'feat' => true,
                'tiers' => [[10, '420.0000'], [100, '310.0000'], [1000, '220.0000']],
                'stock' => ['on_hand' => 20000, 'bin' => 'B2-R01', 'low' => 1000],
                'attrs' => [
                    'capacitance' => ['100 nF', '0.000000100000', null, 'F'],
                    'supply_voltage' => ['50 V', '50.000000000000', null, 'V'],
                    'tolerance' => ['10 %', '10.000000000000', null, '%'],
                    'operating_temp_max' => ['125 °C', '125.000000000000', null, '°C'],
                    'package_case' => ['0603 (1608)', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'capacitors', 'brand' => 'murata',
                'sku' => 'EW-CAP-GRM21BR61E106KA73L', 'mpn' => 'GRM21BR61E106KA73L',
                'name' => 'Tụ gốm dán MLCC 0805 10µF 25V X5R ±10% Murata',
                'short' => 'MLCC Ceramic Capacitor 10µF 25V X5R ±10%, 0805, Lọc nguồn DC-DC',
                'pkg' => 'cut_tape', 'moq' => 10, 'mult' => 10, 'esd' => false, 'new' => true, 'feat' => false,
                'tiers' => [[10, '1250.0000'], [100, '950.0000'], [1000, '720.0000']],
                'stock' => ['on_hand' => 8500, 'bin' => 'B2-R02', 'low' => 400],
                'attrs' => [
                    'capacitance' => ['10 µF', '0.000010000000', null, 'F'],
                    'supply_voltage' => ['25 V', '25.000000000000', null, 'V'],
                    'tolerance' => ['10 %', '10.000000000000', null, '%'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['0805 (2012)', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],

            // 3. Cảm biến (3 items)
            [
                'cat' => 'env-sensors', 'brand' => 'texas-instruments',
                'sku' => 'EW-SNS-TMP117AIDRVR', 'mpn' => 'TMP117AIDRVR',
                'name' => 'Cảm biến nhiệt độ số độ chính xác cao ±0.1°C I2C TMP117',
                'short' => 'High-Precision Digital Temperature Sensor ±0.1°C, 1.8V–5.5V, WSON-6',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => true, 'feat' => true,
                'tiers' => [[1, '78000.0000'], [10, '71000.0000'], [50, '64000.0000']],
                'stock' => ['on_hand' => 140, 'bin' => 'C1-R01', 'low' => 15],
                'attrs' => [
                    'supply_voltage' => ['3.3 V', '1.800000000000', '5.500000000000', 'V'],
                    'current_rating' => ['0.00015 A', '0.000150000000', null, 'A'],
                    'operating_temp_max' => ['150 °C', '150.000000000000', null, '°C'],
                    'package_case' => ['WSON-6', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'current-motion-sensors', 'brand' => 'texas-instruments',
                'sku' => 'EW-SNS-INA219AIDCNR', 'mpn' => 'INA219AIDCNR',
                'name' => 'IC Cảm biến dòng điện & công suất I2C 26V INA219',
                'short' => 'Bidirectional Current/Power Monitor 0–26V Bus, I2C, SOT-23-8',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => false,
                'tiers' => [[1, '48000.0000'], [10, '43500.0000'], [50, '39000.0000']],
                'stock' => ['on_hand' => 220, 'bin' => 'C1-R03', 'low' => 20],
                'attrs' => [
                    'supply_voltage' => ['5 V', '3.000000000000', '5.500000000000', 'V'],
                    'current_rating' => ['3.2 A', '3.200000000000', null, 'A'],
                    'operating_temp_max' => ['125 °C', '125.000000000000', null, '°C'],
                    'package_case' => ['SOT-23-8', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'current-motion-sensors', 'brand' => 'stmicroelectronics',
                'sku' => 'EW-SNS-VL53L0XCXV0DH', 'mpn' => 'VL53L0XCXV0DH/1',
                'name' => 'Cảm biến khoảng cách Laser Time-of-Flight 2m VL53L0X',
                'short' => 'ToF Laser Ranging Sensor up to 2m, I2C, 2.8V, Optical LGA-12',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => true, 'feat' => false,
                'tiers' => [[1, '95000.0000'], [10, '88000.0000'], [50, '81000.0000']],
                'stock' => ['on_hand' => 95, 'bin' => 'C1-R05', 'low' => 15],
                'attrs' => [
                    'supply_voltage' => ['2.8 V', '2.600000000000', '3.500000000000', 'V'],
                    'current_rating' => ['0.02 A', '0.020000000000', null, 'A'],
                    'operating_temp_max' => ['70 °C', '70.000000000000', null, '°C'],
                    'package_case' => ['LGA-12', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],

            // 4. Đầu nối & Cáp (3 items)
            [
                'cat' => 'terminal-headers', 'brand' => 'te-connectivity',
                'sku' => 'EW-CON-282836-2', 'mpn' => '282836-2',
                'name' => 'Terminal Block 2 Chân Bước 5.0mm 300V 13.5A TE Connectivity',
                'short' => 'PCB Screw Terminal Block 2-Pos 5.0mm Pitch, 300V, 13.5A, Xanh lá',
                'pkg' => 'bulk', 'moq' => 5, 'mult' => 5, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[5, '6500.0000'], [50, '5400.0000'], [200, '4600.0000']],
                'stock' => ['on_hand' => 1400, 'bin' => 'D1-R01', 'low' => 100],
                'attrs' => [
                    'supply_voltage' => ['300 V', '300.000000000000', null, 'V'],
                    'current_rating' => ['13.5 A', '13.500000000000', null, 'A'],
                    'operating_temp_max' => ['105 °C', '105.000000000000', null, '°C'],
                    'package_case' => ['2-Pos 5.0mm', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],
            [
                'cat' => 'usb-industrial-connectors', 'brand' => 'te-connectivity',
                'sku' => 'EW-CON-2305018-2', 'mpn' => '2305018-2',
                'name' => 'Đầu nối USB Type-C Receptacle 16-Pin SMD 5A TE Connectivity',
                'short' => 'USB Type-C 2.0 Receptacle, 16-Pin SMD, 20V 5A Power Delivery',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => true, 'feat' => false,
                'tiers' => [[1, '18500.0000'], [10, '16200.0000'], [100, '13800.0000']],
                'stock' => ['on_hand' => 620, 'bin' => 'D1-R04', 'low' => 50],
                'attrs' => [
                    'supply_voltage' => ['20 V', '20.000000000000', null, 'V'],
                    'current_rating' => ['5 A', '5.000000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['USB-C 16-Pin', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'terminal-headers', 'brand' => 'te-connectivity',
                'sku' => 'EW-CON-5-146280-4', 'mpn' => '5-146280-4',
                'name' => 'Thanh Header Đực 4 Chân Bước 2.54mm Mạ Vàng TE AMPMODU',
                'short' => 'Breakaway Pin Header 4-Pos 2.54mm Straight, 3A, Gold Flash',
                'pkg' => 'bulk', 'moq' => 5, 'mult' => 5, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[5, '3800.0000'], [50, '3100.0000'], [250, '2600.0000']],
                'stock' => ['on_hand' => 2100, 'bin' => 'D1-R06', 'low' => 150],
                'attrs' => [
                    'supply_voltage' => ['250 V', '250.000000000000', null, 'V'],
                    'current_rating' => ['3 A', '3.000000000000', null, 'A'],
                    'operating_temp_max' => ['105 °C', '105.000000000000', null, '°C'],
                    'package_case' => ['4-Pos 2.54mm', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],

            // 5. Cơ điện & Rơ-le (3 items)
            [
                'cat' => 'relays', 'brand' => 'omron',
                'sku' => 'EW-RLY-G5LE-14-DC5', 'mpn' => 'G5LE-14-DC5',
                'name' => 'Rơ-le Điện từ 5VDC SPDT 10A 250VAC Omron G5LE',
                'short' => 'General Purpose Power Relay 5VDC Coil, SPDT 10A 250VAC, PCB Mount',
                'pkg' => 'tray', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => false, 'feat' => true,
                'tiers' => [[1, '26000.0000'], [10, '23500.0000'], [50, '21000.0000']],
                'stock' => ['on_hand' => 480, 'bin' => 'E1-R01', 'low' => 40],
                'attrs' => [
                    'supply_voltage' => ['5 V', '5.000000000000', null, 'V'],
                    'current_rating' => ['10 A', '10.000000000000', null, 'A'],
                    'power_rating' => ['0.4 W', '0.400000000000', null, 'W'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['SPDT 5-Pin', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],
            [
                'cat' => 'relays', 'brand' => 'omron',
                'sku' => 'EW-RLY-G3MB-202P-DC5', 'mpn' => 'G3MB-202P-DC5',
                'name' => 'Rơ-le Bán dẫn SSR 5VDC Tải 2A 240VAC Zero-Cross Omron',
                'short' => 'Solid State Relay 5VDC Input, 2A 240VAC Output, Zero-Cross, SIP-4',
                'pkg' => 'tube', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => false,
                'tiers' => [[1, '68000.0000'], [10, '62000.0000'], [50, '56000.0000']],
                'stock' => ['on_hand' => 190, 'bin' => 'E1-R02', 'low' => 20],
                'attrs' => [
                    'supply_voltage' => ['5 V', '5.000000000000', null, 'V'],
                    'current_rating' => ['2 A', '2.000000000000', null, 'A'],
                    'power_rating' => ['480 W', '480.000000000000', null, 'W'],
                    'operating_temp_max' => ['80 °C', '80.000000000000', null, '°C'],
                    'package_case' => ['SIP-4', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],
            [
                'cat' => 'switches', 'brand' => 'omron',
                'sku' => 'EW-SWT-B3F-1000', 'mpn' => 'B3F-1000',
                'name' => 'Nút nhấn Tactile 6x6mm Lực nhấn 100gf Omron B3F-1000',
                'short' => 'Tactile Switch 6x6mm SPST-NO, 24VDC 50mA, Through Hole',
                'pkg' => 'bulk', 'moq' => 5, 'mult' => 5, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[5, '4500.0000'], [50, '3800.0000'], [200, '3200.0000']],
                'stock' => ['on_hand' => 1800, 'bin' => 'E1-R05', 'low' => 100],
                'attrs' => [
                    'supply_voltage' => ['24 V', '24.000000000000', null, 'V'],
                    'current_rating' => ['0.05 A', '0.050000000000', null, 'A'],
                    'operating_temp_max' => ['70 °C', '70.000000000000', null, '°C'],
                    'package_case' => ['6x6mm 4-Pin', null, null, null],
                    'mounting_type' => ['Through Hole', null, null, null],
                ],
            ],

            // 6. Nguồn & Quản lý năng lượng (3 items)
            [
                'cat' => 'ac-dc-supplies', 'brand' => 'mean-well',
                'sku' => 'EW-PWR-LRS-150-24', 'mpn' => 'LRS-150-24',
                'name' => 'Bộ nguồn tổ ong Mean Well LRS-150-24 24VDC 6.5A 156W',
                'short' => 'Enclosed Switching Power Supply 24V 6.5A 156W, Low Profile 30mm',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => false, 'feat' => true,
                'tiers' => [[1, '465000.0000'], [5, '440000.0000'], [20, '415000.0000']],
                'stock' => ['on_hand' => 64, 'bin' => 'F1-R01', 'low' => 8],
                'attrs' => [
                    'supply_voltage' => ['24 V', '24.000000000000', null, 'V'],
                    'current_rating' => ['6.5 A', '6.500000000000', null, 'A'],
                    'power_rating' => ['156 W', '156.000000000000', null, 'W'],
                    'operating_temp_max' => ['70 °C', '70.000000000000', null, '°C'],
                    'mounting_type' => ['Panel Mount', null, null, null],
                ],
            ],
            [
                'cat' => 'ac-dc-supplies', 'brand' => 'mean-well',
                'sku' => 'EW-PWR-HDR-60-24', 'mpn' => 'HDR-60-24',
                'name' => 'Nguồn DIN-Rail siêu mỏng Mean Well HDR-60-24 24VDC 2.5A 60W',
                'short' => 'Ultra Slim Step Shape DIN-Rail Power Supply 24V 2.5A 60W, Class II',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => true, 'feat' => false,
                'tiers' => [[1, '390000.0000'], [5, '368000.0000'], [20, '345000.0000']],
                'stock' => ['on_hand' => 52, 'bin' => 'F1-R02', 'low' => 8],
                'attrs' => [
                    'supply_voltage' => ['24 V', '24.000000000000', null, 'V'],
                    'current_rating' => ['2.5 A', '2.500000000000', null, 'A'],
                    'power_rating' => ['60 W', '60.000000000000', null, 'W'],
                    'operating_temp_max' => ['70 °C', '70.000000000000', null, '°C'],
                    'mounting_type' => ['DIN Rail', null, null, null],
                ],
            ],
            [
                'cat' => 'dc-dc-converters', 'brand' => 'mean-well',
                'sku' => 'EW-PWR-DDR-30G-5', 'mpn' => 'DDR-30G-5',
                'name' => 'Bộ chuyển đổi DC-DC DIN-Rail 9–36V ra 5V 6A 30W Mean Well',
                'short' => 'Isolated DIN-Rail DC-DC Converter 9–36VDC In, 5VDC 6A 30W Out',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[1, '540000.0000'], [5, '510000.0000'], [20, '485000.0000']],
                'stock' => ['on_hand' => 38, 'bin' => 'F1-R04', 'low' => 5],
                'attrs' => [
                    'supply_voltage' => ['5 V', '5.000000000000', null, 'V'],
                    'current_rating' => ['6 A', '6.000000000000', null, 'A'],
                    'power_rating' => ['30 W', '30.000000000000', null, 'W'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['DIN-Rail 35mm', null, null, null],
                    'mounting_type' => ['DIN Rail', null, null, null],
                ],
            ],

            // 7. Kit phát triển & IoT (4 items)
            [
                'cat' => 'mcu-dev-boards', 'brand' => 'stmicroelectronics',
                'sku' => 'EW-KIT-NUCLEO-F446RE', 'mpn' => 'NUCLEO-F446RE',
                'name' => 'Kit thực hành STM32 Nucleo-64 NUCLEO-F446RE tích hợp ST-LINK',
                'short' => 'STM32F446RET6 180MHz, Arduino Uno V3 & ST Morpho, tích hợp ST-LINK/V2-1',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => true,
                'tiers' => [[1, '420000.0000'], [5, '395000.0000'], [20, '370000.0000']],
                'stock' => ['on_hand' => 75, 'bin' => 'G1-R01', 'low' => 10],
                'attrs' => [
                    'supply_voltage' => ['5 V', '3.300000000000', '5.000000000000', 'V'],
                    'clock_frequency' => ['180 MHz', '180000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.5 A', '0.500000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['Nucleo-64 Board', null, null, null],
                ],
            ],
            [
                'cat' => 'mcu-dev-boards', 'brand' => 'espressif',
                'sku' => 'EW-KIT-ESP32-S3-DEVKITC-1', 'mpn' => 'ESP32-S3-DEVKITC-1-N8R8',
                'name' => 'Board phát triển IoT/AIoT ESP32-S3-DevKitC-1 (8MB Flash / 8MB PSRAM)',
                'short' => 'Dual-Core LX7 240MHz, Wi-Fi + BLE 5.0, USB-OTG, chuẩn thực hành IoT HUIT',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => true, 'feat' => true,
                'tiers' => [[1, '245000.0000'], [10, '228000.0000'], [50, '210000.0000']],
                'stock' => ['on_hand' => 160, 'bin' => 'G1-R02', 'low' => 15],
                'attrs' => [
                    'supply_voltage' => ['5 V', '3.300000000000', '5.000000000000', 'V'],
                    'clock_frequency' => ['240 MHz', '240000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.5 A', '0.500000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['DevKitC-1', null, null, null],
                ],
            ],
            [
                'cat' => 'wireless-iot-modules', 'brand' => 'espressif',
                'sku' => 'EW-IOT-ESP32-WROOM-32E', 'mpn' => 'ESP32-WROOM-32E-N4',
                'name' => 'Module Wi-Fi & Bluetooth BLE ESP32-WROOM-32E 4MB Flash',
                'short' => 'ESP32-D0WD-V3 Dual-Core 240MHz, 4MB SPI Flash, Anten PCB tích hợp',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => true,
                'tiers' => [[1, '82000.0000'], [10, '75000.0000'], [100, '68000.0000']],
                'stock' => ['on_hand' => 540, 'bin' => 'G1-R04', 'low' => 40],
                'attrs' => [
                    'supply_voltage' => ['3.3 V', '3.000000000000', '3.600000000000', 'V'],
                    'clock_frequency' => ['240 MHz', '240000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.5 A', '0.500000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['SMD Module 18x25.5mm', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],
            [
                'cat' => 'wireless-iot-modules', 'brand' => 'espressif',
                'sku' => 'EW-IOT-ESP32-C6-WROOM-1', 'mpn' => 'ESP32-C6-WROOM-1-N4',
                'name' => 'Module Wi-Fi 6 / Zigbee / Thread RISC-V ESP32-C6-WROOM-1',
                'short' => 'RISC-V 160MHz, Wi-Fi 6, BLE 5.3, IEEE 802.15.4 Matter/Zigbee, 4MB Flash',
                'pkg' => 'cut_tape', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => true, 'feat' => false,
                'tiers' => [[1, '94000.0000'], [10, '86000.0000'], [100, '79000.0000']],
                'stock' => ['on_hand' => 230, 'bin' => 'G1-R05', 'low' => 25],
                'attrs' => [
                    'supply_voltage' => ['3.3 V', '3.000000000000', '3.600000000000', 'V'],
                    'clock_frequency' => ['160 MHz', '160000000.000000000000', null, 'MHz'],
                    'current_rating' => ['0.4 A', '0.400000000000', null, 'A'],
                    'operating_temp_max' => ['85 °C', '85.000000000000', null, '°C'],
                    'package_case' => ['SMD Module 18x25.5mm', null, null, null],
                    'mounting_type' => ['SMD', null, null, null],
                ],
            ],

            // 8. Dụng cụ hàn & Đo kiểm (3 items)
            [
                'cat' => 'soldering-esd', 'brand' => 'stmicroelectronics',
                'sku' => 'EW-TLS-STLINK-V3MINIE', 'mpn' => 'STLINK-V3MINIE',
                'name' => 'Mạch nạp & Gỡ lỗi nhỏ gọn STLINK-V3MINIE USB-C cho STM32',
                'short' => 'In-Circuit Debugger/Programmer cho STM32, SWD/VCP, USB-C, 1.65V–3.6V',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => true, 'feat' => true,
                'tiers' => [[1, '310000.0000'], [5, '292000.0000'], [20, '275000.0000']],
                'stock' => ['on_hand' => 88, 'bin' => 'H1-R01', 'low' => 10],
                'attrs' => [
                    'supply_voltage' => ['5 V', '5.000000000000', null, 'V'],
                    'power_rating' => ['1.5 W', '1.500000000000', null, 'W'],
                    'operating_temp_max' => ['50 °C', '50.000000000000', null, '°C'],
                    'mounting_type' => ['Benchtop', null, null, null],
                ],
            ],
            [
                'cat' => 'soldering-esd', 'brand' => 'te-connectivity',
                'sku' => 'EW-TLS-ESD-MAT-6040', 'mpn' => 'EW-ESD-MAT-6040',
                'name' => 'Thảm cao su chống tĩnh điện ESD 600x400mm kèm dây nối đất',
                'short' => 'Thảm ESD 2 lớp tiêu chuẩn phòng Lab điện tử, điện trở bề mặt 10^6–10^9 Ω',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => false, 'new' => false, 'feat' => false,
                'tiers' => [[1, '285000.0000'], [5, '265000.0000'], [20, '245000.0000']],
                'stock' => ['on_hand' => 45, 'bin' => 'H1-R03', 'low' => 5],
                'attrs' => [
                    'supply_voltage' => ['0 V', '0.000000000000', null, 'V'],
                    'power_rating' => ['0 W', '0.000000000000', null, 'W'],
                    'operating_temp_max' => ['180 °C', '180.000000000000', null, '°C'],
                    'mounting_type' => ['Benchtop', null, null, null],
                ],
            ],
            [
                'cat' => 'test-measurement', 'brand' => 'texas-instruments',
                'sku' => 'EW-TLS-USB2ANY', 'mpn' => 'USB2ANY',
                'name' => 'Bộ giao tiếp kiểm thử I2C / SPI / UART / GPIO TI USB2ANY',
                'short' => 'Interface Adapter hỗ trợ đo kiểm I2C, SPI, UART, PWM, ADC cho mạch EVM',
                'pkg' => 'box', 'moq' => 1, 'mult' => 1, 'esd' => true, 'new' => false, 'feat' => false,
                'tiers' => [[1, '1450000.0000'], [5, '1380000.0000']],
                'stock' => ['on_hand' => 14, 'bin' => 'H1-R05', 'low' => 3],
                'attrs' => [
                    'supply_voltage' => ['5 V', '5.000000000000', null, 'V'],
                    'current_rating' => ['0.3 A', '0.300000000000', null, 'A'],
                    'operating_temp_max' => ['60 °C', '60.000000000000', null, '°C'],
                    'mounting_type' => ['Benchtop', null, null, null],
                ],
            ],
        ];

        $receipt = InventoryReceipt::firstOrCreate(
            ['receipt_number' => 'RCV-20261201-INIT'],
            [
                'supplier_id' => $supplier->id,
                'status' => 'received',
                'currency' => 'VND',
                'total_cost' => '0.00',
                'reference_no' => 'INIT-SEED-HUIT-2026',
                'notes' => 'Phiếu nhập kho khởi tạo danh mục kỹ thuật ElecWeb HUIT.',
                'received_at' => now(),
            ]
        );

        $productsBySku = [];
        $totalReceiptCost = '0.00';

        foreach ($catalog as $item) {
            $basePrice = $item['tiers'][0][1];
            $brand = $brands[$item['brand']];
            $category = $categories[$item['cat']];

            $product = Product::updateOrCreate(
                ['elecweb_sku' => $item['sku']],
                [
                    'category_id' => $category->id,
                    'brand_id' => $brand->id,
                    'mpn' => $item['mpn'],
                    'mpn_normalized' => Product::normalizeMpn($item['mpn']),
                    'slug' => strtolower($brand->slug.'-'.preg_replace('/[^a-zA-Z0-9]+/', '-', $item['mpn'])),
                    'name' => $item['name'],
                    'short_description' => $item['short'],
                    'description' => "{$item['name']}. {$item['short']}. Phân phối chính hãng bởi ElecWeb HUIT.",
                    'lifecycle_status' => 'active',
                    'packaging_type' => $item['pkg'],
                    'moq' => $item['moq'],
                    'order_multiple' => $item['mult'],
                    'rohs_compliant' => true,
                    'rohs_status' => 'compliant',
                    'esd_sensitive' => $item['esd'],
                    'vat_rate' => '0.1000',
                    'base_price' => $basePrice,
                    'currency' => 'VND',
                    'lead_time_days' => 2,
                    'image_path' => self::PRODUCT_CLOUDINARY_IMAGES[$item['sku']] ?? null,
                    'is_new' => $item['new'],
                    'is_featured' => $item['feat'],
                    'is_active' => true,
                    'meta_title' => "{$item['mpn']} {$brand->name} | ElecWeb HUIT",
                    'meta_description' => $item['short'],
                ]
            );

            $productsBySku[$item['sku']] = $product;

            foreach ($item['tiers'] as [$minQty, $unitPrice]) {
                ProductPriceTier::updateOrCreate(
                    ['product_id' => $product->id, 'min_qty' => $minQty],
                    ['unit_price' => $unitPrice, 'currency' => 'VND']
                );
            }

            // Manufacturer lookup link — explicitly typed `manufacturer_page` (NEVER falsely labeled as a PDF Datasheet)
            ProductDocument::where('product_id', $product->id)
                ->where('doc_type', 'datasheet')
                ->where('external_url', 'like', '%/search?q=%')
                ->delete();

            ProductDocument::updateOrCreate(
                ['product_id' => $product->id, 'doc_type' => 'manufacturer_page'],
                [
                    'title' => "Trang tra cứu hãng {$item['mpn']} ({$brand->name})",
                    'external_url' => "{$brand->website_url}/search?q=".urlencode($item['mpn']),
                    'mime_type' => 'text/html',
                    'sort_order' => 1,
                ]
            );

            foreach ($item['attrs'] as $attrCode => [$valText, $valNum, $valMax, $unit]) {
                if (! isset($attributes[$attrCode])) {
                    continue;
                }
                ProductAttributeValue::updateOrCreate(
                    ['product_id' => $product->id, 'attribute_id' => $attributes[$attrCode]->id],
                    [
                        'value_text' => $valText,
                        'value_numeric' => $valNum,
                        'value_numeric_max' => $valMax,
                        'display_unit' => $unit,
                    ]
                );
            }

            $balance = InventoryBalance::firstOrCreate(
                ['product_id' => $product->id],
                [
                    'on_hand' => $item['stock']['on_hand'],
                    'reserved' => 0,
                    'bin_location' => $item['stock']['bin'],
                    'low_stock_threshold' => $item['stock']['low'],
                    'reorder_qty' => $item['stock']['low'] * 3,
                    'last_counted_at' => now(),
                ]
            );

            if ($balance->wasRecentlyCreated) {
                $unitCost = bcmul($basePrice, '0.7000', 4);
                $lineCost = bcmul($unitCost, (string) $item['stock']['on_hand'], 2);
                $totalReceiptCost = bcadd($totalReceiptCost, $lineCost, 2);

                InventoryReceiptItem::create([
                    'receipt_id' => $receipt->id,
                    'product_id' => $product->id,
                    'quantity' => $item['stock']['on_hand'],
                    'unit_cost' => $unitCost,
                    'line_cost' => $lineCost,
                    'lot_number' => 'LOT-2026-12',
                    'bin_location' => $item['stock']['bin'],
                ]);

                StockLedger::create([
                    'product_id' => $product->id,
                    'movement_type' => StockMovementType::Receipt,
                    'delta_on_hand' => $item['stock']['on_hand'],
                    'delta_reserved' => 0,
                    'balance_on_hand_after' => $item['stock']['on_hand'],
                    'balance_reserved_after' => 0,
                    'reference_type' => 'receipt',
                    'reference_id' => $receipt->id,
                    'note' => 'Nhập kho khởi tạo ElecWeb HUIT',
                ]);
            }
        }

        if (bccomp($totalReceiptCost, '0.00', 2) > 0) {
            $receipt->update(['total_cost' => $totalReceiptCost]);
        }

        // Cross references (alternatives & accessories for PDP and BOM tool)
        $crossRefs = [
            ['EW-MCU-STM32F103C8T6', 'EW-MCU-STM32F407VGT6', 'upgrade', 'Nâng cấp từ Cortex-M3 72MHz lên Cortex-M4 168MHz FPU.'],
            ['EW-KIT-NUCLEO-F446RE', 'EW-TLS-STLINK-V3MINIE', 'accessory', 'Mạch nạp/debug rời chuẩn SWD USB-C tương thích STM32.'],
            ['EW-IOT-ESP32-WROOM-32E', 'EW-IOT-ESP32-C6-WROOM-1', 'upgrade', 'Nâng cấp lên Wi-Fi 6 & IEEE 802.15.4 Matter/Zigbee.'],
            ['EW-PWR-HDR-60-24', 'EW-PWR-LRS-150-24', 'functional_equivalent', 'Cùng mức áp 24VDC, công suất cao hơn (156W so với 60W).'],
        ];

        foreach ($crossRefs as [$srcSku, $dstSku, $relation, $note]) {
            if (! isset($productsBySku[$srcSku], $productsBySku[$dstSku])) {
                continue;
            }
            $src = $productsBySku[$srcSku];
            $dst = $productsBySku[$dstSku];

            ProductCrossReference::updateOrCreate(
                [
                    'product_id' => $src->id,
                    'related_product_id' => $dst->id,
                    'relation_type' => $relation,
                ],
                [
                    'target_brand_name' => $dst->brand?->name,
                    'target_mpn' => $dst->mpn,
                    'compatibility_notes' => $note,
                    'is_verified' => true,
                ]
            );
        }
    }
}
