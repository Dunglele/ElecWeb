<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RfqStatus;
use App\Enums\RmaStatus;
use App\Models\IdempotencyKey;
use App\Models\InventoryBalance;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPriceTier;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class DomainInvariantsTest extends TestCase
{
    public function test_order_state_machine_enforces_adr_0002_cod_pickup_rma_and_terminal_rules(): void
    {
        // Online payment flow
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Confirmed));
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Expired));
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Cancelled));
        $this->assertFalse(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Shipped));

        // COD path without online payment webhook
        $this->assertTrue(OrderStatus::PendingConfirmation->canTransitionTo(OrderStatus::Confirmed));
        $this->assertTrue(OrderStatus::PendingConfirmation->canTransitionTo(OrderStatus::Cancelled));
        $this->assertTrue(OrderStatus::PendingConfirmation->allowsReservationRelease());

        // Carrier shipping & HUIT counter pickup (packed -> delivered without external tracking)
        $this->assertTrue(OrderStatus::Packed->canTransitionTo(OrderStatus::Shipped));
        $this->assertTrue(OrderStatus::Packed->canTransitionTo(OrderStatus::Delivered));
        $this->assertTrue(OrderStatus::Packed->allowsReservationRelease());
        $this->assertFalse(OrderStatus::Shipped->allowsReservationRelease());

        $pickupOrder = new Order(['shipping_method' => 'huit_pickup', 'grand_total' => '500000.00', 'refunded_amount' => '150000.00']);
        $carrierOrder = new Order(['shipping_method' => 'standard_national', 'grand_total' => '500000.00', 'refunded_amount' => '500000.00']);
        $this->assertFalse($pickupOrder->requiresExternalTrackingNumber());
        $this->assertTrue($carrierOrder->requiresExternalTrackingNumber());
        $this->assertSame('350000.00', $pickupOrder->remainingRefundableAmount());
        $this->assertFalse($pickupOrder->isFullyRefunded());
        $this->assertTrue($carrierOrder->isFullyRefunded());

        // Completed orders remain eligible for RMA and full refund
        $this->assertTrue(OrderStatus::Delivered->allowsRma());
        $this->assertTrue(OrderStatus::Completed->allowsRma());
        $this->assertTrue(OrderStatus::Completed->canTransitionTo(OrderStatus::Refunded));
        $this->assertFalse(OrderStatus::Cancelled->allowsRma());

        // Hard terminal states (cancelled/expired/refunded) must never resurrect into active fulfillment
        $this->assertTrue(OrderStatus::Cancelled->isTerminal());
        $this->assertTrue(OrderStatus::Expired->isTerminal());
        $this->assertTrue(OrderStatus::Refunded->isTerminal());
        $this->assertFalse(OrderStatus::Expired->canTransitionTo(OrderStatus::Confirmed));
        $this->assertFalse(OrderStatus::Cancelled->canTransitionTo(OrderStatus::Confirmed));
        $this->assertFalse(OrderStatus::Expired->canTransitionTo(OrderStatus::Shipped));
    }

    public function test_payment_rfq_and_rma_state_machines_enforce_valid_flows(): void
    {
        $this->assertTrue(PaymentStatus::PendingVerification->canTransitionTo(PaymentStatus::LateException));
        $this->assertTrue(PaymentStatus::Expired->canTransitionTo(PaymentStatus::LateException));
        $this->assertTrue(PaymentStatus::Cancelled->canTransitionTo(PaymentStatus::LateException));
        $this->assertTrue(PaymentStatus::Failed->canTransitionTo(PaymentStatus::LateException));
        $this->assertTrue(PaymentStatus::Expired->requiresVerifiedCallbackFor(PaymentStatus::LateException));
        $this->assertFalse(PaymentStatus::Expired->canTransitionTo(PaymentStatus::Succeeded));
        $this->assertTrue(PaymentStatus::LateException->canTransitionTo(PaymentStatus::RefundPending));
        $this->assertTrue(PaymentStatus::RefundPending->canTransitionTo(PaymentStatus::PartiallyRefunded));
        $this->assertTrue(PaymentStatus::PartiallyRefunded->canTransitionTo(PaymentStatus::RefundPending));
        $this->assertTrue(PaymentStatus::RefundPending->canTransitionTo(PaymentStatus::Refunded));
        $this->assertFalse(PaymentStatus::LateException->canTransitionTo(PaymentStatus::Succeeded));

        $this->assertTrue(RfqStatus::Quoted->canTransitionTo(RfqStatus::Accepted));
        $this->assertTrue(RfqStatus::Accepted->canTransitionTo(RfqStatus::ConvertedToOrder));
        $this->assertFalse(RfqStatus::Expired->canTransitionTo(RfqStatus::ConvertedToOrder));

        $this->assertTrue(RmaStatus::Inspected->canTransitionTo(RmaStatus::ResolvedRefunded));
        $this->assertTrue(RmaStatus::Inspected->canTransitionTo(RmaStatus::ResolvedReplaced));
        $this->assertFalse(RmaStatus::Submitted->canTransitionTo(RmaStatus::ResolvedReplaced));
    }

    public function test_inventory_balance_computes_available_and_checks_invariant(): void
    {
        $balance = new InventoryBalance([
            'on_hand' => 100,
            'reserved' => 25,
            'low_stock_threshold' => 80,
        ]);

        $this->assertSame(75, $balance->available);
        $this->assertTrue($balance->isLowStock());
        $this->assertTrue($balance->satisfiesInvariant());

        $invalid = new InventoryBalance([
            'on_hand' => 10,
            'reserved' => 12,
        ]);
        $this->assertFalse($invalid->satisfiesInvariant());
    }

    public function test_product_moq_and_order_multiple_enforces_quantity_modulo_multiple(): void
    {
        $standard = new Product(['moq' => 10, 'order_multiple' => 10]);
        $this->assertFalse($standard->isValidOrderQuantity(5));
        $this->assertFalse($standard->isValidOrderQuantity(15));
        $this->assertTrue($standard->isValidOrderQuantity(10));
        $this->assertTrue($standard->isValidOrderQuantity(120));

        // Edge case: moq = 25, order_multiple = 10 -> must enforce quantity >= moq AND quantity % multiple == 0
        $nonDivisibleMoq = new Product(['moq' => 25, 'order_multiple' => 10]);
        $this->assertFalse($nonDivisibleMoq->isValidOrderQuantity(20));
        $this->assertFalse($nonDivisibleMoq->isValidOrderQuantity(25));
        $this->assertTrue($nonDivisibleMoq->isValidOrderQuantity(30));
        $this->assertFalse($nonDivisibleMoq->isValidOrderQuantity(35));
        $this->assertTrue($nonDivisibleMoq->isValidOrderQuantity(40));
    }

    public function test_product_vat_preserves_4_decimal_intermediate_precision_and_rounds_half_up_at_line_totals(): void
    {
        $product = new Product([
            'mpn' => 'STM32F407-VG/T6',
            'moq' => 10,
            'order_multiple' => 10,
            'base_price' => '250.5550',
            'vat_rate' => '0.1000',
        ]);

        $product->setRelation('priceTiers', new Collection([
            new ProductPriceTier(['min_qty' => 10, 'unit_price' => '250.5550']),
            new ProductPriceTier(['min_qty' => 100, 'unit_price' => '180.1235']),
            new ProductPriceTier(['min_qty' => 1000, 'unit_price' => '110.2550']),
        ]));

        $this->assertSame('STM32F407VGT6', Product::normalizeMpn('STM32F407-VG/T6'));

        // Intermediate unit price with VAT must retain 4 decimal places with HALF_UP rounding (not truncated to 2dp)
        $this->assertSame('121.2805', $product->calculatePriceWithVat('110.2550'));
        // 180.1235 * 1.1 = 198.13585 -> HALF_UP at 4dp = 198.1359
        $this->assertSame('198.1359', $product->calculatePriceWithVat('180.1235'));

        // Line total rounding at 2dp preserves fractional unit precision across 1000 units:
        // 110.2550 * 1000 = 110255.00, VAT 10% = 11025.50, Total = 121280.50
        $line1000 = $product->calculateLinePricing(1000);
        $this->assertSame(1000, $line1000['tier_min_qty']);
        $this->assertSame('110.2550', $line1000['unit_price_excl_vat']);
        $this->assertSame('121.2805', $line1000['unit_price_incl_vat']);
        $this->assertSame('110255.00', $line1000['line_subtotal']);
        $this->assertSame('11025.50', $line1000['line_vat']);
        $this->assertSame('121280.50', $line1000['line_total']);

        // HALF_UP check at 2dp line rounding: 180.1235 * 100 = 18012.35, VAT 10% = 1801.235 -> 1801.24
        $line100 = $product->calculateLinePricing(100);
        $this->assertSame('18012.35', $line100['line_subtotal']);
        $this->assertSame('1801.24', $line100['line_vat']);
        $this->assertSame('19813.59', $line100['line_total']);
    }

    public function test_idempotency_key_belongs_to_actor_blocks_cross_subject_replay(): void
    {
        $key = new IdempotencyKey([
            'scope' => 'order.create',
            'actor_type' => 'user',
            'actor_identifier' => 'user:10',
            'user_id' => 10,
        ]);

        $this->assertTrue($key->belongsToActor('user', 'user:10', 10));
        $this->assertFalse($key->belongsToActor('user', 'user:11', 11));
        $this->assertFalse($key->belongsToActor('guest_cart', 'user:10', null));
        $this->assertFalse($key->belongsToActor('user', 'user:10', 99));
    }

    public function test_db_backup_and_restore_scripts_enforce_tcp_protocol_umask_and_gzip_gate(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $backupScript = (string) file_get_contents($projectRoot.'/scripts/db-backup.sh');
        $restoreScript = (string) file_get_contents($projectRoot.'/scripts/db-restore.sh');

        $this->assertStringContainsString('umask 077', $backupScript);
        $this->assertStringContainsString('mysqldump --protocol=TCP -h "${DB_HOST_VAL}" -P "${DB_PORT_VAL}"', $backupScript);
        $this->assertStringContainsString('gzip -t "${TMP_FILE}"', $backupScript);
        $this->assertStringContainsString('mv -n "${TMP_FILE}" "${OUTPUT_FILE}"', $backupScript);

        $this->assertStringContainsString('gzip -t "${BACKUP_FILE}"', $restoreScript);
        $this->assertStringContainsString('mysql --protocol=TCP --default-character-set=utf8mb4 -h "${DB_HOST_VAL}" -P "${DB_PORT_VAL}"', $restoreScript);
        $this->assertStringContainsString('--confirm-restore', $restoreScript);
    }
}
