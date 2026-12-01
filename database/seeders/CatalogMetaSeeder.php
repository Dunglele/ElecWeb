<?php

namespace Database\Seeders;

use App\Models\CmsContent;
use App\Models\Coupon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogMetaSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['group' => 'store', 'key' => 'store_name', 'value' => 'ElecWeb HUIT', 'value_type' => 'string', 'is_public' => true],
            ['group' => 'store', 'key' => 'hotline_technical', 'value' => '028-3816-1673', 'value_type' => 'string', 'is_public' => true],
            ['group' => 'pricing', 'key' => 'default_currency', 'value' => 'VND', 'value_type' => 'string', 'is_public' => true],
            ['group' => 'pricing', 'key' => 'default_vat_rate', 'value' => '0.1000', 'value_type' => 'decimal', 'is_public' => true],
            ['group' => 'pricing', 'key' => 'cod_max_order_amount', 'value' => '5000000.00', 'value_type' => 'decimal', 'is_public' => true],
            ['group' => 'pricing', 'key' => 'esd_packaging_fee', 'value' => '15000.00', 'value_type' => 'decimal', 'is_public' => true],
            ['group' => 'inventory', 'key' => 'reservation_ttl_minutes', 'value' => '15', 'value_type' => 'integer', 'is_public' => false],
        ];

        foreach ($settings as $setting) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $setting['key']],
                array_merge($setting, ['updated_at' => now(), 'created_at' => now()])
            );
        }

        Coupon::updateOrCreate(
            ['code' => 'HUITSV10'],
            [
                'name' => 'Ưu đãi Sinh viên & Lab HUIT 10%',
                'description' => 'Áp dụng cho tài khoản Sinh viên/Giảng viên HUIT đã xác minh.',
                'discount_type' => 'percent',
                'discount_value' => '10.00',
                'max_discount_amount' => '200000.00',
                'min_order_amount' => '100000.00',
                'eligible_account_type' => 'huit_student',
                'usage_limit' => 500,
                'per_user_limit' => 5,
                'is_active' => true,
            ]
        );

        Coupon::updateOrCreate(
            ['code' => 'ELECWEB50K'],
            [
                'name' => 'Giảm 50.000đ đơn linh kiện từ 500.000đ',
                'description' => 'Mã ưu đãi đơn hàng linh kiện điện tử cho mọi tài khoản.',
                'discount_type' => 'fixed',
                'discount_value' => '50000.00',
                'max_discount_amount' => '50000.00',
                'min_order_amount' => '500000.00',
                'eligible_account_type' => 'all',
                'usage_limit' => 200,
                'per_user_limit' => 2,
                'is_active' => true,
            ]
        );

        CmsContent::updateOrCreate(
            ['slug' => 'utility-notice-huit-pickup'],
            [
                'type' => 'utility_notice',
                'title' => 'Miễn phí nhận hàng trực tiếp tại Quầy Hỗ trợ Linh kiện — Cơ sở HUIT',
                'summary' => 'Hỗ trợ sinh viên & phòng thí nghiệm nhận linh kiện thực hành trong ngày.',
                'status' => 'published',
                'sort_order' => 1,
                'published_at' => now(),
            ]
        );

        CmsContent::updateOrCreate(
            ['slug' => 'faq-esd-warranty-policy'],
            [
                'type' => 'faq',
                'title' => 'Quy chuẩn đóng gói chống tĩnh điện (ESD) và chính sách RMA',
                'summary' => 'Linh kiện bán dẫn, MCU và cảm biến nhạy cảm tĩnh điện được đóng gói túi ESD chuẩn phòng lab.',
                'body' => 'Mọi linh kiện có cờ esd_sensitive được khuyến nghị chọn gói ESD Safe Packaging khi đặt hàng.',
                'status' => 'published',
                'sort_order' => 1,
                'published_at' => now(),
            ]
        );
    }
}
