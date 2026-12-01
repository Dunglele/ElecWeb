<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Bom;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPriceTier;
use App\Models\User;
use App\Services\Tools\BomService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class ToolsAndBomTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_compare_supports_two_to_five_products_and_caps_at_five(): void
    {
        $products = Product::query()->orderBy('id')->take(6)->get();
        $ids = $products->pluck('id')->all();

        // Empty / 1 product renders clean empty state
        $this->get('/compare?ids[]='.$ids[0])
            ->assertOk()
            ->assertViewIs('storefront.compare')
            ->assertViewHas('products', fn ($col) => $col->count() === 1);

        // Passing 6 IDs caps strictly at 5 and preserves order
        $qs = http_build_query(['ids' => $ids]);
        $resp = $this->get('/compare?'.$qs);
        $resp->assertOk();
        $compared = $resp->viewData('products');
        $this->assertCount(5, $compared);
        $this->assertSame(array_slice($ids, 0, 5), $compared->pluck('id')->all());
    }

    public function test_bom_csv_import_matching_cross_reference_multiplier_save_share_export_and_cart_push(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Make STM32F103C8T6 out-of-stock (has verified cross-ref upgrade -> STM32F407VGT6)
        $stm103 = Product::where('elecweb_sku', 'EW-MCU-STM32F103C8T6')->firstOrFail();
        $stm103->inventoryBalance()->update(['reserved' => $stm103->inventoryBalance->on_hand]);

        // Set low available stock (5) on NUCLEO-F446RE so qty=2 * 10 boards = 20 triggers insufficient_stock
        $nucleo = Product::where('elecweb_sku', 'EW-KIT-NUCLEO-F446RE')->firstOrFail();
        $nucleo->inventoryBalance()->update(['on_hand' => 5, 'reserved' => 0]);

        // Upload CSV with Altium-style headers + formula-injection test in designator
        $csvContent = implode("\n", [
            'Part,Qty,RefDes',
            'STM32F407VGT6,2,=U1+U2',
            'NUCLEO-F446RE,2,J1',
            'STM32F103C8T6,1,U3',
            'UNKNOWN-PART-999,5,X1',
        ]);
        $file = UploadedFile::fake()->createWithContent('altium-bom.csv', $csvContent);

        $importResp = $this->actingAs($user)->post('/bom/import', [
            'bom_file' => $file,
            'col_mpn' => 'Part',
            'col_qty' => 'Qty',
            'col_designator' => 'RefDes',
        ]);
        $importResp->assertRedirect('/bom');

        // Recalculate × 10 boards -> STM32F407VGT6 total qty = 20 (hits 10+ tier: 152,000 VND instead of 165,000!)
        $this->actingAs($user)->post('/bom/recalculate', [
            'board_multiplier' => 10,
        ])->assertRedirect('/bom');

        $bomPage = $this->actingAs($user)->get('/bom');
        $bomPage->assertOk();
        $items = $bomPage->viewData('items');
        $this->assertCount(4, $items);

        $line1 = $items->firstWhere('raw_mpn', 'STM32F407VGT6');
        $this->assertSame('matched', $line1->match_status);
        $this->assertSame('152000.0000', (string) $line1->unit_price_cached);

        $line2 = $items->firstWhere('raw_mpn', 'NUCLEO-F446RE');
        $this->assertSame('insufficient_stock', $line2->match_status);
        $this->assertNotNull($line2->suggestedProduct); // STLINK-V3MINIE cross-ref

        $line3 = $items->firstWhere('raw_mpn', 'STM32F103C8T6');
        $this->assertSame('out_of_stock', $line3->match_status);
        $this->assertSame('STM32F407VGT6', $line3->suggestedProduct?->mpn);

        $line4 = $items->firstWhere('raw_mpn', 'UNKNOWN-PART-999');
        $this->assertSame('unmatched', $line4->match_status);

        // Save BOM project & verify read-only share link
        $saveResp = $this->actingAs($user)->post('/bom/save', [
            'name' => 'Đồ án Xe tự hành STM32',
            'board_multiplier' => 10,
            'enable_share' => 1,
        ]);
        $bom = Bom::where('user_id', $user->id)->firstOrFail();
        $saveResp->assertRedirect('/bom?bom_id='.$bom->id);
        $this->assertNotNull($bom->share_token);
        $this->assertTrue($bom->is_public_readonly);

        // Public read-only share link works for guest; invalid token returns 404
        $this->get('/bom/share/'.$bom->share_token)
            ->assertOk()
            ->assertViewHas('isReadOnly', true)
            ->assertSee('Đồ án Xe tự hành STM32');
        $this->get('/bom/share/invalid-token-xyz')->assertNotFound();

        // Owner can export CSV (with formula neutralization) & PDF; non-owner gets 403
        $csvExport = $this->actingAs($user)->get("/bom/{$bom->id}/export?format=csv");
        $csvExport->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvExport->headers->get('Content-Type'));
        $this->assertStringContainsString("'=U1+U2", $csvExport->getContent());

        $pdfExport = $this->actingAs($user)->get("/bom/{$bom->id}/export?format=pdf");
        $pdfExport->assertOk();
        $this->assertSame('application/pdf', $pdfExport->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfExport->getContent());

        $this->actingAs($otherUser)->get("/bom/{$bom->id}/export?format=csv")->assertForbidden();

        // Push valid matched BOM items into active cart (only line1 matched; 3 skipped)
        $this->actingAs($user)->post('/bom/add-to-cart', [
            'bom_id' => $bom->id,
            'board_multiplier' => 10,
        ])->assertRedirect('/cart');

        $cart = Cart::where('user_id', $user->id)->where('status', 'active')->with('items')->firstOrFail();
        $this->assertCount(1, $cart->items);
        $this->assertSame(20, (int) $cart->items->first()->quantity);
        $this->assertSame('152000.0000', (string) $cart->items->first()->unit_price_cached);
    }

    public function test_bom_import_rejects_disallowed_file_extensions(): void
    {
        $badFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');

        $this->post('/bom/import', [
            'bom_file' => $badFile,
        ])->assertSessionHasErrors('bom_file');
    }

    public function test_tools_track_order_and_support_ticket_flows_work(): void
    {
        // Calculators page
        $this->get('/tools')
            ->assertOk()
            ->assertViewIs('storefront.tools');

        // Guest order tracking requires BOTH order_code AND matching email/phone
        Order::create([
            'order_code' => 'DH20261201-TRK1',
            'guest_name' => 'Nguyen Van A',
            'guest_email' => 'guest@huit.edu.vn',
            'guest_phone' => '0901-234-567',
            'status' => OrderStatus::Shipped,
            'payment_status' => 'paid',
            'payment_method' => 'vietqr',
            'shipping_method' => 'express_hcm',
            'currency' => 'VND',
            'vat_mode' => 'excl_vat',
            'vat_rate' => '0.1000',
            'subtotal_amount' => '165000.00',
            'discount_amount' => '0.00',
            'vat_amount' => '16500.00',
            'shipping_fee' => '25000.00',
            'esd_packaging_fee' => '0.00',
            'grand_total' => '206500.00',
            'refunded_amount' => '0.00',
            'tracking_number' => 'VNPOST-998877',
            'internal_notes' => 'SECRET_INTERNAL_NOTE',
        ]);

        // Matching email -> found, internal_notes masked
        $foundByEmail = $this->get('/track-order?order_code=DH20261201-TRK1&contact=GUEST@HUIT.EDU.VN');
        $foundByEmail->assertOk()
            ->assertViewHas('notFound', false)
            ->assertSee('DH20261201-TRK1')
            ->assertSee('VNPOST-998877')
            ->assertDontSee('SECRET_INTERNAL_NOTE');

        // Matching normalized phone -> found
        $this->get('/track-order?order_code=DH20261201-TRK1&contact=0901234567')
            ->assertOk()
            ->assertViewHas('notFound', false);

        // Wrong contact -> not found
        $this->get('/track-order?order_code=DH20261201-TRK1&contact=attacker@example.com')
            ->assertOk()
            ->assertViewHas('notFound', true)
            ->assertDontSee('VNPOST-998877');

        // Support center GET + POST valid & invalid
        $this->get('/support')->assertOk()->assertViewIs('storefront.support');

        $this->post('/support', [
            'name' => 'Tran Minh Khoa',
            'email' => 'khoa@huit.edu.vn',
            'mpn' => 'STM32F103C8T6',
            'topic' => 'part_replacement',
            'message' => 'Cần tư vấn mã MCU STM32 chân tương thích có sẵn kho HUIT.',
        ])->assertRedirect('/support')->assertSessionHas('status');

        $this->assertSame(1, DB::table('support_tickets')->where('related_mpn', 'STM32F103C8T6')->count());

        $this->post('/support', [
            'name' => 'Bad Topic',
            'email' => 'bad@example.com',
            'topic' => 'invalid_topic',
            'message' => 'Tin nhắn hợp lệ dài hơn mười ký tự.',
        ])->assertSessionHasErrors('topic');
    }

    public function test_bom_import_handles_missing_optional_col_params_and_rejects_oversize_and_malformed_xlsx(): void
    {
        // 1. POST with ONLY raw_lines (no col_mpn/col_qty/col_designator keys) -> no 500
        $this->post('/bom/import', [
            'raw_lines' => "STM32F407VGT6, 2, U1\n",
        ])->assertRedirect('/bom');

        // 2. POST with ONLY bom_file (no col_* keys) -> no 500
        $csvOnly = UploadedFile::fake()->createWithContent('simple.csv', "MPN,Quantity,Designator\nSTM32F407VGT6,1,U1\n");
        $this->post('/bom/import', [
            'bom_file' => $csvOnly,
        ])->assertRedirect('/bom');

        // 3. Oversize CSV (> 500 rows) MUST be rejected with validation error (never silently truncated)
        $tooManyRows = "MPN,Quantity,Designator\n".str_repeat("STM32F407VGT6,1,U1\n", 505);
        $oversizeCsv = UploadedFile::fake()->createWithContent('huge.csv', $tooManyRows);
        $this->post('/bom/import', [
            'bom_file' => $oversizeCsv,
        ])->assertSessionHasErrors('bom_file');

        // 4. Malformed XLSX with huge column reference (XFD1) and XXE DOCTYPE MUST be rejected
        if (class_exists(ZipArchive::class)) {
            $tmpCol = tempnam(sys_get_temp_dir(), 'ew_xlsx_col_').'.xlsx';
            $zip = new ZipArchive;
            $zip->open($tmpCol, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet><sheetData><row r="1"><c r="XFD1" t="inlineStr"><is><t>STM32F407VGT6</t></is></c></row></sheetData></worksheet>');
            $zip->close();

            $badColFile = new UploadedFile($tmpCol, 'bad-col.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->post('/bom/import', ['bom_file' => $badColFile])->assertSessionHasErrors('bom_file');
            @unlink($tmpCol);

            $tmpXxe = tempnam(sys_get_temp_dir(), 'ew_xlsx_xxe_').'.xlsx';
            $zip2 = new ZipArchive;
            $zip2->open($tmpXxe, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip2->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><worksheet><sheetData/></worksheet>');
            $zip2->close();

            $xxeFile = new UploadedFile($tmpXxe, 'xxe.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->post('/bom/import', ['bom_file' => $xxeFile])->assertSessionHasErrors('bom_file');
            @unlink($tmpXxe);
        }
    }

    public function test_bom_packaging_prefers_minimal_moq_variant_and_quotes_effective_moq_quantity(): void
    {
        $category = Category::where('slug', 'resistors')->firstOrFail();
        $brand = Brand::where('slug', 'vishay')->firstOrFail();

        // Create Cut Tape (MOQ=10, stock=500) AND Tape & Reel (MOQ=3000, stock=50000) for same MPN
        $cutTape = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'elecweb_sku' => 'EW-RES-PKG-CT',
            'mpn' => 'RC0603-PKG-TEST',
            'packaging_type' => 'cut_tape',
            'slug' => 'vishay-rc0603-pkg-test-ct',
            'name' => 'Resistor Cut Tape',
            'moq' => 10,
            'order_multiple' => 10,
            'base_price' => '300.0000',
            'is_active' => true,
            'lifecycle_status' => 'active',
        ]);
        ProductPriceTier::create(['product_id' => $cutTape->id, 'min_qty' => 10, 'unit_price' => '300.0000', 'currency' => 'VND']);
        InventoryBalance::create(['product_id' => $cutTape->id, 'on_hand' => 500, 'reserved' => 0]);

        $reel = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'elecweb_sku' => 'EW-RES-PKG-TR',
            'mpn' => 'RC0603-PKG-TEST',
            'packaging_type' => 'tape_reel',
            'slug' => 'vishay-rc0603-pkg-test-tr',
            'name' => 'Resistor Full Reel',
            'moq' => 3000,
            'order_multiple' => 3000,
            'base_price' => '80.0000',
            'is_active' => true,
            'lifecycle_status' => 'active',
        ]);
        ProductPriceTier::create(['product_id' => $reel->id, 'min_qty' => 3000, 'unit_price' => '80.0000', 'currency' => 'VND']);
        InventoryBalance::create(['product_id' => $reel->id, 'on_hand' => 50000, 'reserved' => 0]);

        $bomService = app(BomService::class);
        $result = $bomService->matchRows([
            ['line_number' => 1, 'raw_mpn' => 'RC0603-PKG-TEST', 'quantity_per_board' => 2, 'designator' => 'R1,R2', 'raw_description' => null],
        ], 1);

        $item = $result['items']->first();
        // MUST choose Cut Tape (MOQ 10) over Reel (MOQ 3000) even though Reel has 100x higher stock!
        $this->assertSame($cutTape->id, $item->matched_product_id);
        $this->assertSame('matched', $item->match_status);
        $this->assertSame(2, (int) $item->requested_qty);
        $this->assertSame(10, (int) $item->effective_qty);
        // Estimated total MUST reflect effective MOQ qty (10 * 300 = 3000.00), NOT raw qty (2 * 300 = 600.00)!
        $this->assertSame('3000.00', $result['estimated_total']);
        $this->assertStringContainsString('MOQ', (string) $item->notes);
    }

    public function test_bom_push_to_cart_checks_aggregate_sku_stock_and_rolls_back_without_lowering_existing_cart(): void
    {
        $user = User::factory()->create();
        $mcu = Product::with('inventoryBalance')->where('elecweb_sku', 'EW-MCU-STM32F407VGT6')->firstOrFail();
        $mcu->inventoryBalance->update(['on_hand' => 10, 'reserved' => 0]);

        // Case A: Two BOM lines for SAME SKU across different designators (6 + 6 = 12 > stock 10)
        // Aggregate matching MUST mark lines insufficient_stock (NOT falsely matched!) AND rollback if pushed.
        $this->actingAs($user)->post('/bom/import', [
            'raw_lines' => "STM32F407VGT6, 6, U1\nSTM32F407VGT6, 6, U2\n",
        ])->assertRedirect('/bom');

        $aggMatch = app(BomService::class)->matchRows([
            ['line_number' => 1, 'raw_mpn' => 'STM32F407VGT6', 'quantity_per_board' => 6, 'designator' => 'U1', 'raw_description' => null],
            ['line_number' => 2, 'raw_mpn' => 'STM32F407VGT6', 'quantity_per_board' => 6, 'designator' => 'U2', 'raw_description' => null],
        ], 1);
        $this->assertSame(0, $aggMatch['summary']['matched']);
        $this->assertSame(2, $aggMatch['summary']['insufficient']);
        $this->assertTrue($aggMatch['items']->every(static fn ($i): bool => $i->match_status === 'insufficient_stock'));

        // And when stock is sufficient (50) for 6 + 6 = 12, aggregate tier pricing (10+ tier) applies to BOTH lines!
        $mcu->inventoryBalance->update(['on_hand' => 50, 'reserved' => 0]);
        $tier10Unit = $mcu->resolveTierPricing(12)['unit_price'];
        $aggTierMatch = app(BomService::class)->matchRows([
            ['line_number' => 1, 'raw_mpn' => 'STM32F407VGT6', 'quantity_per_board' => 6, 'designator' => 'U1', 'raw_description' => null],
            ['line_number' => 2, 'raw_mpn' => 'STM32F407VGT6', 'quantity_per_board' => 6, 'designator' => 'U2', 'raw_description' => null],
        ], 1);
        $this->assertSame(2, $aggTierMatch['summary']['matched']);
        $this->assertSame($tier10Unit, (string) $aggTierMatch['items'][0]->unit_price_cached);
        $this->assertSame($tier10Unit, (string) $aggTierMatch['items'][1]->unit_price_cached);

        // Reset stock to 10 for push-to-cart rollback verification
        $mcu->inventoryBalance->update(['on_hand' => 10, 'reserved' => 0]);
        // Force two matched items in-memory to also verify Core CartService::addMany atomic rollback
        $forcedItems = $aggTierMatch['items'];
        $threw = false;
        try {
            app(BomService::class)->pushItemsToCart($forcedItems, 1, $user, 'bom-agg-test');
        } catch (\InvalidArgumentException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Core CartService::addMany must reject aggregate 6+6 > 10.');
        $this->assertSame(0, CartItem::count(), 'Aggregate SKU overflow across BOM lines must rollback cleanly.');

        // Case B: Existing cart has 6 units + BOM tries to add 6 more (= 12 > stock 10) -> MUST keep existing qty = 6 untouched!
        $cart = Cart::create(['user_id' => $user->id, 'status' => 'active', 'currency' => 'VND', 'vat_mode' => 'excl_vat']);
        $existingLine = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $mcu->id,
            'quantity' => 6,
            'customer_reference' => 'EXISTING-U1',
            'unit_price_cached' => '165000.0000',
        ]);

        $this->actingAs($user)->post('/bom/import', [
            'raw_lines' => "STM32F407VGT6, 6, BOM-U2\n",
        ])->assertRedirect('/bom');

        $this->actingAs($user)->post('/bom/add-to-cart', [
            'board_multiplier' => 1,
        ])->assertSessionHasErrors('bom');

        $this->assertSame(6, (int) $existingLine->fresh()->quantity, 'Existing cart quantity must NEVER be lowered or altered on overflow.');
        $this->assertSame(1, CartItem::where('cart_id', $cart->id)->count());
    }

    public function test_bom_rejects_non_positive_decimal_scientific_and_overflow_quantities(): void
    {
        foreach ([
            "STM32F407VGT6, -5, U1\n",
            "STM32F407VGT6, 0, U1\n",
            "STM32F407VGT6, 1.5, U1\n",
            "STM32F407VGT6, 1e18, U1\n",
            "STM32F407VGT6, abc, U1\n",
        ] as $badLines) {
            $this->post('/bom/import', [
                'raw_lines' => $badLines,
            ])->assertSessionHasErrors('bom_file');
        }

        // Bounded qty * multiplier overflow guard: 500000 * 1000 = 500_000_000 > MAX_TOTAL_LINE_QTY (10_000_000)
        $this->post('/bom/import', [
            'raw_lines' => "STM32F407VGT6, 500000, U1\n",
            'board_multiplier' => 1000,
        ])->assertSessionHasErrors('bom_file');
    }

    public function test_bom_dompdf_export_renders_all_rows_without_truncating_at_40(): void
    {
        $user = User::factory()->create();
        $rows = [];
        for ($i = 1; $i <= 55; $i++) {
            $rows[] = [
                'line_number' => $i,
                'raw_mpn' => $i === 55 ? 'LINE-55-STM32-SENTINEL' : 'STM32F407VGT6',
                'quantity_per_board' => 1,
                'designator' => 'U'.$i,
                'raw_description' => null,
            ];
        }

        $bom = app(BomService::class)->persistForUser($user, 'BOM 55 Dòng Tiếng Việt', $rows, 1);
        $pdfResp = $this->actingAs($user)->get("/bom/{$bom->id}/export?format=pdf");
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', $pdfResp->headers->get('Content-Type'));
        $binary = (string) $pdfResp->getContent();
        $this->assertStringStartsWith('%PDF-', $binary);
        // 55 rows spans multiple A4 pages in Dompdf
        $this->assertGreaterThan(1, substr_count($binary, '/Type /Page'));
    }
}
