<?php

namespace Tests\Feature;

use App\Jobs\SendOrderConfirmationEmailJob;
use App\Models\Address;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VatProfile;
use App\Models\VnAddressDataset;
use App\Models\VnAdminUnit;
use App\Services\Address\VnAddressService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\VnAdminUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VnAdminAddress2026Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_dataset_metadata_counts_leading_zeros_dac_khu_and_idempotent_seeding(): void
    {
        $dataset = VnAddressDataset::where('version', 'v5.2.0')->firstOrFail();

        $this->assertTrue($dataset->is_active);
        $this->assertSame('388/NQ-UBTVQH16', $dataset->latest_decree);
        $this->assertStringContainsString('thanglequoc/vietnamese-provinces-database', $dataset->source_url);
        $this->assertSame('2026-09-20', $dataset->effective_date->toDateString());
        $this->assertNotNull($dataset->retrieved_at);
        $this->assertSame(
            '1ddf7ef51dae6c6f54f06ef8334f6ee28098e8fcb8ce88b3fe874c6ae4a60378',
            $dataset->checksum
        );
        $this->assertSame(34, $dataset->province_count);
        $this->assertSame(3321, $dataset->ward_count);

        $this->assertSame(34, VnAdminUnit::provinces()->count());
        $this->assertSame(3321, VnAdminUnit::wards()->count());

        // Leading zeros preserved strictly as string codes
        $hanoi = VnAdminUnit::provinces()->where('code', '01')->firstOrFail();
        $this->assertSame('01', $hanoi->code);
        $this->assertSame('Thành phố Hà Nội', $hanoi->name);
        $this->assertSame('Thành phố', $hanoi->unit_type);

        $baDinh = VnAdminUnit::wards()->where('code', '00004')->firstOrFail();
        $this->assertSame('00004', $baDinh->code);
        $this->assertSame('01', $baDinh->parent_code);
        $this->assertSame('Phường Ba Đình', $baDinh->name);
        $this->assertSame('Phường', $baDinh->unit_type);

        // Special zone (Đặc khu) supported cleanly
        $vanDon = VnAdminUnit::wards()->where('code', '06994')->firstOrFail();
        $this->assertSame('06994', $vanDon->code);
        $this->assertSame('Đặc khu Vân Đồn', $vanDon->name);
        $this->assertSame('Đặc khu', $vanDon->unit_type);

        // Idempotent re-seeding keeps exact counts without duplicates
        $this->seed(VnAdminUnitSeeder::class);
        $this->assertSame(1, VnAddressDataset::count());
        $this->assertSame(34, VnAdminUnit::provinces()->count());
        $this->assertSame(3321, VnAdminUnit::wards()->count());

        // Inactive status support: deactivating a unit excludes it from API & validation
        $vanDon->update(['status' => 'inactive', 'effective_to' => '2026-12-31']);
        $service = app(VnAddressService::class);
        $service->clearCache();

        $this->assertNull($service->resolveValidPair($vanDon->parent_code, '06994'));
        $activeWards = $service->wards($vanDon->parent_code, 'van don');
        $this->assertSame([], $activeWards);
    }

    public function test_internal_api_supports_diacritic_insensitive_search_and_validation(): void
    {
        // Provinces: full list (34)
        $allProv = $this->getJson('/api/vn-addresses/provinces');
        $allProv->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('dataset_version', 'v5.2.0')
            ->assertJsonPath('effective_date', '2026-09-20')
            ->assertJsonCount(34, 'items');

        // Diacritic-insensitive province search: "ho chi minh"
        $hcmResp = $this->getJson('/api/vn-addresses/provinces?q=ho+chi+minh');
        $hcmResp->assertOk();
        $hcmItems = $hcmResp->json('items');
        $this->assertNotEmpty($hcmItems);
        $this->assertSame('Thành phố Hồ Chí Minh', $hcmItems[0]['name']);

        // Missing province_code on wards endpoint returns 422
        $this->getJson('/api/vn-addresses/wards')->assertStatus(422);

        // Diacritic-insensitive ward search: "ba dinh" in Hanoi ('01')
        $baDinhResp = $this->getJson('/api/vn-addresses/wards?province_code=01&q=ba+dinh');
        $baDinhResp->assertOk()
            ->assertJsonPath('province_code', '01');
        $baDinhItems = collect($baDinhResp->json('items'));
        $this->assertTrue($baDinhItems->contains(fn (array $w): bool => $w['code'] === '00004' && $w['name'] === 'Phường Ba Đình'));

        // Diacritic-insensitive Đặc khu search: "van don" (handles đ/Đ -> d)
        $vanDonUnit = VnAdminUnit::wards()->where('code', '06994')->firstOrFail();
        $vanDonResp = $this->getJson('/api/vn-addresses/wards?province_code='.$vanDonUnit->parent_code.'&q=van+don');
        $vanDonResp->assertOk();
        $vanDonItems = collect($vanDonResp->json('items'));
        $this->assertTrue(
            $vanDonItems->contains(fn (array $w): bool => $w['code'] === '06994' && $w['unit_type'] === 'Đặc khu')
        );
    }

    public function test_account_address_and_vat_profile_support_2level_without_district_and_reject_mismatched_pairs(): void
    {
        $user = User::factory()->create();
        $hcm = VnAdminUnit::provinces()->where('search_text', 'like', '%ho chi minh%')->firstOrFail();

        // Mismatched pair: HCM province code + Hanoi Ba Dinh ward code ('00004') -> rejected with 422 JSON
        $this->actingAs($user)
            ->postJson('/account/addresses', [
                'recipient_name' => 'Nguyen Van Test',
                'phone' => '0909123456',
                'province_code' => $hcm->code,
                'ward_code' => '00004',
                'street_address' => '140 Lê Trọng Tấn',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ward_code']);

        // Valid 2-level address WITHOUT district -> succeeds
        $this->actingAs($user)
            ->post('/account/addresses', [
                'recipient_name' => 'Tran 2 Cap',
                'phone' => '0909888777',
                'email' => 'tran2cap@elecweb.test',
                'province_code' => '01',
                'ward_code' => '00004',
                'street_address' => '19 Hoàng Diệu',
                'is_default' => 1,
            ])
            ->assertRedirect('/account/addresses');

        $addr = Address::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(Address::MODEL_VN_2LEVEL, $addr->address_model);
        $this->assertSame('01', $addr->province_code);
        $this->assertSame('00004', $addr->ward_code);
        $this->assertSame('Thành phố Hà Nội', $addr->province);
        $this->assertSame('Phường Ba Đình', $addr->ward);
        $this->assertNull($addr->district);
        $this->assertSame('v5.2.0', $addr->address_dataset_version);
        $this->assertSame('19 Hoàng Diệu, Phường Ba Đình, Thành phố Hà Nội', $addr->formattedAddress());

        // VAT profile rejects mismatched (province_code, ward_code) pair
        $this->actingAs($user)
            ->postJson('/account/vat-profiles', [
                'company_name' => 'Công ty TNHH Mạch Điện HUIT',
                'tax_code' => '0316890123',
                'registered_address' => '140 Lê Trọng Tấn',
                'province_code' => $hcm->code,
                'ward_code' => '00004',
                'invoice_email' => 'vat@huit.local',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ward_code']);

        // Valid VAT profile with 2-level codes (Đặc khu Vân Đồn) succeeds without district
        $vanDon = VnAdminUnit::wards()->where('code', '06994')->firstOrFail();
        $this->actingAs($user)
            ->post('/account/vat-profiles', [
                'company_name' => 'Công ty TNHH Đặc Khu Điện Tử',
                'tax_code' => '5701234567',
                'registered_address' => 'Khu đô thị Cái Rồng',
                'province_code' => $vanDon->parent_code,
                'ward_code' => '06994',
                'invoice_email' => 'ketoan@vandon.local',
                'is_default' => 1,
            ])
            ->assertRedirect('/account/addresses');

        $vp = VatProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($vanDon->parent_code, $vp->province_code);
        $this->assertSame('06994', $vp->ward_code);
        $this->assertSame('Đặc khu Vân Đồn', $vp->ward_name);
        $this->assertSame('v5.2.0', $vp->address_dataset_version);
    }

    public function test_legacy_3level_address_is_preserved_intact_without_ambiguous_auto_mapping(): void
    {
        $user = User::factory()->create();

        $legacy = Address::create([
            'user_id' => $user->id,
            'recipient_name' => 'Le Legacy',
            'phone' => '0901222333',
            'email' => 'legacy@elecweb.test',
            'province' => 'TP. Hồ Chí Minh',
            'district' => 'Quận Tân Phú',
            'ward' => 'Phường Tây Thạnh',
            'street_address' => '140 Lê Trọng Tấn',
            'is_default' => true,
        ]);

        $legacy->refresh();
        $this->assertSame(Address::MODEL_LEGACY, $legacy->address_model);
        $this->assertTrue($legacy->isLegacy());
        $this->assertNull($legacy->province_code);
        $this->assertNull($legacy->ward_code);
        $this->assertNull($legacy->address_dataset_version);
        $this->assertSame('Quận Tân Phú', $legacy->district);
        $this->assertSame(
            '140 Lê Trọng Tấn, Phường Tây Thạnh, Quận Tân Phú, TP. Hồ Chí Minh',
            $legacy->formattedAddress()
        );

        // Account addresses page renders legacy address & badge untouched
        $this->actingAs($user)
            ->get('/account/addresses')
            ->assertOk()
            ->assertSee('Quận Tân Phú')
            ->assertSee('Địa chỉ cũ 3 cấp');
    }

    public function test_checkout_validates_pair_and_freezes_immutable_2level_order_snapshot(): void
    {
        Mail::fake();
        Queue::fake([SendOrderConfirmationEmailJob::class]);

        $user = User::factory()->create(['email' => 'vn2026@elecweb.test']);
        $mcu = Product::where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $hcm = VnAdminUnit::provinces()->where('search_text', 'like', '%ho chi minh%')->firstOrFail();

        $this->actingAs($user)
            ->post('/cart/items', ['sku' => $mcu->elecweb_sku, 'quantity' => 1])
            ->assertRedirect('/cart');

        // Checkout Step 1 rejects mismatched (shipping_province_code, shipping_ward_code) with 422
        $this->actingAs($user)
            ->postJson('/checkout/details', [
                'step' => 1,
                'next_step' => 2,
                'address_name' => 'Nguyen 2 Cap',
                'address_phone' => '0909111222',
                'address_email' => 'vn2026@elecweb.test',
                'address_line1' => '140 Lê Trọng Tấn',
                'shipping_province_code' => $hcm->code,
                'shipping_ward_code' => '00004', // Hanoi ward!
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['shipping_ward_code']);

        // Valid 2-level Step 1 WITHOUT district succeeds
        $this->actingAs($user)
            ->post('/checkout/details', [
                'step' => 1,
                'next_step' => 2,
                'address_name' => 'Nguyen 2 Cap',
                'address_phone' => '0909111222',
                'address_email' => 'vn2026@elecweb.test',
                'address_line1' => '19 Hoàng Diệu',
                'shipping_province_code' => '01',
                'shipping_ward_code' => '00004',
            ])
            ->assertRedirect('/checkout?step=2');

        // Step 2 with VAT 2-level codes
        $vanDon = VnAdminUnit::wards()->where('code', '06994')->firstOrFail();
        $this->actingAs($user)
            ->post('/checkout/details', [
                'step' => 2,
                'next_step' => 3,
                'shipping_method' => 'standard_national',
                'vat_invoice_requested' => '1',
                'vat_company_name' => 'Phòng Lab Nhúng HUIT',
                'vat_tax_code' => '0316890555',
                'vat_address' => 'Khu đô thị Cái Rồng',
                'vat_province_code' => $vanDon->parent_code,
                'vat_ward_code' => '06994',
                'vat_email' => 'lab@huit.local',
            ])
            ->assertRedirect('/checkout?step=3');

        // Step 3 place order
        $this->actingAs($user)
            ->post('/checkout/order', [
                'idempotency_key' => 'vn2026-order-idem-0001',
                'payment_method' => 'cod',
            ])
            ->assertRedirect();

        $order = Order::where('user_id', $user->id)->latest('id')->firstOrFail();
        $snap = $order->shipping_address_snapshot_json;

        $this->assertSame('01', $snap['province_code']);
        $this->assertSame('00004', $snap['ward_code']);
        $this->assertSame('Thành phố Hà Nội', $snap['province']);
        $this->assertSame('Phường Ba Đình', $snap['ward']);
        $this->assertNull($snap['district']);
        $this->assertSame('v5.2.0', $snap['dataset_version']);
        $this->assertSame(Address::MODEL_VN_2LEVEL, $snap['address_model']);

        $vatSnap = $order->vat_profile_snapshot_json;
        $this->assertSame($vanDon->parent_code, $vatSnap['province_code']);
        $this->assertSame('06994', $vatSnap['ward_code']);
        $this->assertSame('Đặc khu Vân Đồn', $vatSnap['ward']);
        $this->assertSame('v5.2.0', $vatSnap['dataset_version']);
        $this->assertSame(Address::MODEL_VN_2LEVEL, $vatSnap['address_model']);

        // Mutating catalog unit name later MUST NOT alter the frozen order snapshot
        VnAdminUnit::wards()->where('code', '00004')->update([
            'name' => 'Phường Ba Đình (Đổi Tên Giả Định)',
            'status' => 'inactive',
        ]);

        $reloadedOrder = Order::findOrFail($order->id);
        $this->assertSame('Phường Ba Đình', $reloadedOrder->shipping_address_snapshot_json['ward']);
        $this->assertSame('00004', $reloadedOrder->shipping_address_snapshot_json['ward_code']);
        $this->assertSame('v5.2.0', $reloadedOrder->shipping_address_snapshot_json['dataset_version']);
    }

    public function test_rollback_feature_flag_degrades_cleanly_while_keeping_legacy_addresses_readable(): void
    {
        config(['commerce.vn_address_two_level_enabled' => false]);

        $user = User::factory()->create();
        Address::create([
            'user_id' => $user->id,
            'recipient_name' => 'Legacy Kept',
            'phone' => '0909444555',
            'province' => 'TP.HCM',
            'district' => 'Tân Phú',
            'ward' => 'Tây Thạnh',
            'street_address' => '140 Lê Trọng Tấn',
            'address_model' => Address::MODEL_LEGACY,
        ]);

        // API degrades gracefully with enabled=false and empty items
        $this->getJson('/api/vn-addresses/provinces')
            ->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonCount(0, 'items');

        $this->getJson('/api/vn-addresses/wards?province_code=01')
            ->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonCount(0, 'items');

        // Account addresses page renders fallback inputs & existing legacy address cleanly
        $this->actingAs($user)
            ->get('/account/addresses')
            ->assertOk()
            ->assertSee('data-vn-address-fallback', false)
            ->assertSee('Legacy Kept')
            ->assertSee('Tân Phú');

        // Free-text address creation without district still succeeds during rollback
        $this->actingAs($user)
            ->post('/account/addresses', [
                'recipient_name' => 'Fallback User',
                'phone' => '0909666777',
                'province' => 'Đà Nẵng',
                'ward' => 'Phường Hải Châu',
                'street_address' => '12 Bạch Đằng',
            ])
            ->assertRedirect('/account/addresses');

        $this->assertDatabaseHas('addresses', [
            'user_id' => $user->id,
            'recipient_name' => 'Fallback User',
            'province' => 'Đà Nẵng',
            'district' => null,
            'ward' => 'Phường Hải Châu',
            'address_model' => Address::MODEL_LEGACY,
        ]);
    }

    public function test_additive_migration_down_and_up_rollback_cleanly(): void
    {
        $user = User::factory()->create();
        Address::create([
            'user_id' => $user->id,
            'recipient_name' => 'Rollback Test',
            'phone' => '0901234567',
            'province' => 'Thành phố Hà Nội',
            'province_code' => '01',
            'district' => null,
            'ward' => 'Phường Ba Đình',
            'ward_code' => '00004',
            'address_dataset_version' => 'v5.2.0',
            'address_model' => Address::MODEL_VN_2LEVEL,
            'street_address' => '19 Hoàng Diệu',
        ]);

        $exitDown = Artisan::call('migrate:rollback', ['--step' => 1]);
        $this->assertSame(0, $exitDown);

        $exitUp = Artisan::call('migrate');
        $this->assertSame(0, $exitUp);
    }
}
