<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Events\ProductStockBecameAvailable;
use App\Models\InventoryBalance;
use App\Models\InventoryReceipt;
use App\Models\InventoryReceiptItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RmaItem;
use App\Models\StockLedger;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Reserve inventory for all order items atomically (ALL-OR-NONE) with deterministic
     * row locking (`ORDER BY product_id ASC FOR UPDATE`) per ADR-0001.
     *
     * @param  Collection<int, OrderItem>  $orderItems
     */
    public function reserveForOrder(Order $order, Collection $orderItems, ?CarbonInterface $expiresAt = null, ?User $actor = null): void
    {
        if ($orderItems->isEmpty()) {
            return;
        }

        // Aggregate required quantities per product_id and sort ascending to prevent deadlocks
        $requiredByProduct = [];
        foreach ($orderItems as $item) {
            $pid = (int) $item->product_id;
            $requiredByProduct[$pid] = ($requiredByProduct[$pid] ?? 0) + (int) $item->quantity;
        }
        ksort($requiredByProduct, SORT_NUMERIC);

        $productIds = array_keys($requiredByProduct);

        /** @var Collection<int, InventoryBalance> $balances */
        $balances = InventoryBalance::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        // ALL-OR-NONE availability check before mutating any row
        foreach ($requiredByProduct as $productId => $neededQty) {
            $balance = $balances->get($productId);
            $available = $balance ? max(0, (int) $balance->on_hand - (int) $balance->reserved) : 0;

            if (! $balance || $available < $neededQty) {
                throw new InsufficientStockException(
                    "Tồn kho khả dụng không đủ cho sản phẩm #{$productId} (cần {$neededQty}, khả dụng {$available})."
                );
            }
        }

        foreach ($orderItems->sortBy('product_id') as $item) {
            /** @var InventoryBalance $balance */
            $balance = $balances->get((int) $item->product_id);
            $qty = (int) $item->quantity;

            $balance->reserved = (int) $balance->reserved + $qty;
            $balance->save();

            StockReservation::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $qty,
                'status' => 'active',
                'expires_at' => $expiresAt,
            ]);

            StockLedger::create([
                'product_id' => $item->product_id,
                'movement_type' => StockMovementType::Reserve,
                'delta_on_hand' => 0,
                'delta_reserved' => $qty,
                'balance_on_hand_after' => (int) $balance->on_hand,
                'balance_reserved_after' => (int) $balance->reserved,
                'reference_type' => 'order',
                'reference_id' => $order->id,
                'actor_id' => $actor?->id,
                'note' => "Giữ chỗ cho đơn {$order->order_code}",
            ]);
        }
    }

    /**
     * Release active reservations for an UNDISPATCHED order (`stock_dispatched_at IS NULL`).
     * Idempotent: repeated calls after release or dispatch return 0 and do not mutate balances.
     * Fires `ProductStockBecameAvailable` after commit when a product transitions from 0 -> >0 available.
     */
    public function releaseForOrder(Order $order, string $reason, ?User $actor = null): int
    {
        return DB::transaction(function () use ($order, $reason, $actor): int {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->stock_dispatched_at !== null) {
                return 0;
            }

            $activeReservations = StockReservation::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'active')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($activeReservations->isEmpty()) {
                return 0;
            }

            $productIds = $activeReservations->pluck('product_id')->unique()->sort()->values()->all();

            /** @var Collection<int, InventoryBalance> $balances */
            $balances = InventoryBalance::query()
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $releasedCount = 0;

            foreach ($activeReservations as $reservation) {
                /** @var InventoryBalance $balance */
                $balance = $balances->get((int) $reservation->product_id);
                $qty = (int) $reservation->quantity;
                $availableBefore = max(0, (int) $balance->on_hand - (int) $balance->reserved);

                $newReserved = max(0, (int) $balance->reserved - $qty);
                $deltaReserved = $newReserved - (int) $balance->reserved;
                $balance->reserved = $newReserved;
                $balance->save();

                $reservation->forceFill([
                    'status' => 'released',
                    'released_at' => now(),
                    'release_reason' => $reason,
                ])->save();

                StockLedger::create([
                    'product_id' => $reservation->product_id,
                    'movement_type' => StockMovementType::Release,
                    'delta_on_hand' => 0,
                    'delta_reserved' => $deltaReserved,
                    'balance_on_hand_after' => (int) $balance->on_hand,
                    'balance_reserved_after' => (int) $balance->reserved,
                    'reference_type' => 'order',
                    'reference_id' => $lockedOrder->id,
                    'actor_id' => $actor?->id,
                    'note' => "Giải phóng giữ chỗ ({$reason}) cho đơn {$lockedOrder->order_code}",
                ]);

                $availableAfter = max(0, (int) $balance->on_hand - (int) $balance->reserved);
                if ($availableBefore <= 0 && $availableAfter > 0) {
                    $pid = (int) $reservation->product_id;
                    DB::afterCommit(fn () => ProductStockBecameAvailable::dispatch($pid, $availableAfter, 'release:'.$reason));
                }

                $releasedCount++;
            }

            return $releasedCount;
        });
    }

    /**
     * Atomically dispatch an order: decrements BOTH `on_hand` and `reserved` exactly once
     * in the same transaction, protected by `orders.stock_dispatched_at` and unique
     * `stock_ledger.idempotency_guard_key` per ADR-0001.
     */
    public function dispatchForOrder(Order $order, ?User $actor = null): int
    {
        return DB::transaction(function () use ($order, $actor): int {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->stock_dispatched_at !== null) {
                return 0;
            }

            $activeReservations = StockReservation::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'active')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            if ($activeReservations->isEmpty()) {
                throw new InsufficientStockException(
                    "Đơn {$lockedOrder->order_code} không có bản ghi giữ chỗ hợp lệ để xuất kho."
                );
            }

            $productIds = $activeReservations->pluck('product_id')->unique()->sort()->values()->all();

            /** @var Collection<int, InventoryBalance> $balances */
            $balances = InventoryBalance::query()
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $dispatchedCount = 0;

            foreach ($activeReservations as $reservation) {
                /** @var InventoryBalance $balance */
                $balance = $balances->get((int) $reservation->product_id);
                $qty = (int) $reservation->quantity;

                if ((int) $balance->on_hand < $qty || (int) $balance->reserved < $qty) {
                    throw new InsufficientStockException(
                        "Tồn kho không khớp để xuất sản phẩm #{$reservation->product_id} cho đơn {$lockedOrder->order_code}."
                    );
                }

                $balance->on_hand = (int) $balance->on_hand - $qty;
                $balance->reserved = (int) $balance->reserved - $qty;
                $balance->save();

                $reservation->forceFill([
                    'status' => 'consumed',
                    'consumed_at' => now(),
                ])->save();

                StockLedger::create([
                    'product_id' => $reservation->product_id,
                    'movement_type' => StockMovementType::Dispatch,
                    'delta_on_hand' => -$qty,
                    'delta_reserved' => -$qty,
                    'balance_on_hand_after' => (int) $balance->on_hand,
                    'balance_reserved_after' => (int) $balance->reserved,
                    'reference_type' => 'order',
                    'reference_id' => $lockedOrder->id,
                    'idempotency_guard_key' => "dispatch:{$lockedOrder->id}:{$reservation->order_item_id}",
                    'actor_id' => $actor?->id,
                    'note' => "Xuất kho bàn giao đơn {$lockedOrder->order_code}",
                ]);

                $dispatchedCount++;
            }

            $lockedOrder->forceFill([
                'stock_dispatched_at' => now(),
            ])->save();

            return $dispatchedCount;
        });
    }

    /**
     * Goods-In Receipt (Nhập kho): creates `inventory_receipts` + `inventory_receipt_items`,
     * increments `on_hand`, appends `stock_ledger` (`receipt`), logs audit, and emits restock event.
     *
     * @param  list<array{product_id: int, quantity: int, unit_cost: string, lot_number?: ?string, bin_location?: ?string, notes?: ?string}>  $items
     */
    public function receiveGoods(
        array $items,
        ?int $supplierId = null,
        ?User $actor = null,
        ?string $referenceNo = null,
        ?string $notes = null,
    ): InventoryReceipt {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Phiếu nhập kho cần tối thiểu 1 dòng linh kiện.']);
        }

        return DB::transaction(function () use ($items, $supplierId, $actor, $referenceNo, $notes): InventoryReceipt {
            $receipt = InventoryReceipt::create([
                'receipt_number' => 'RCV-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'supplier_id' => $supplierId,
                'received_by' => $actor?->id,
                'status' => 'received',
                'currency' => (string) config('commerce.currency', 'VND'),
                'total_cost' => '0.00',
                'reference_no' => $referenceNo,
                'notes' => $notes,
                'received_at' => now(),
            ]);

            $productIds = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            $balances = InventoryBalance::query()
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $totalCost = '0.00';

            foreach ($items as $entry) {
                $pid = (int) $entry['product_id'];
                $qty = (int) $entry['quantity'];
                if ($qty < 1) {
                    throw ValidationException::withMessages(['items' => 'Số lượng nhập kho phải >= 1.']);
                }

                $unitCost = Product::roundDecimalHalfUp((string) ($entry['unit_cost'] ?? '0.0000'), 4);
                $lineCost = Product::roundDecimalHalfUp(bcmul($unitCost, (string) $qty, 6), 2);
                $totalCost = bcadd($totalCost, $lineCost, 2);

                /** @var InventoryBalance $balance */
                $balance = $balances->get($pid) ?? InventoryBalance::create([
                    'product_id' => $pid,
                    'on_hand' => 0,
                    'reserved' => 0,
                    'bin_location' => $entry['bin_location'] ?? null,
                    'low_stock_threshold' => 10,
                ]);
                $balances->put($pid, $balance);

                $availableBefore = max(0, (int) $balance->on_hand - (int) $balance->reserved);
                $balance->on_hand = (int) $balance->on_hand + $qty;
                if (! empty($entry['bin_location'])) {
                    $balance->bin_location = (string) $entry['bin_location'];
                }
                $balance->save();

                InventoryReceiptItem::create([
                    'receipt_id' => $receipt->id,
                    'product_id' => $pid,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'line_cost' => $lineCost,
                    'lot_number' => $entry['lot_number'] ?? null,
                    'bin_location' => $entry['bin_location'] ?? $balance->bin_location,
                    'notes' => $entry['notes'] ?? null,
                ]);

                StockLedger::create([
                    'product_id' => $pid,
                    'movement_type' => StockMovementType::Receipt,
                    'delta_on_hand' => $qty,
                    'delta_reserved' => 0,
                    'balance_on_hand_after' => (int) $balance->on_hand,
                    'balance_reserved_after' => (int) $balance->reserved,
                    'reference_type' => 'receipt',
                    'reference_id' => $receipt->id,
                    'actor_id' => $actor?->id,
                    'note' => "Nhập kho phiếu {$receipt->receipt_number}",
                ]);

                $availableAfter = max(0, (int) $balance->on_hand - (int) $balance->reserved);
                if ($availableBefore <= 0 && $availableAfter > 0) {
                    DB::afterCommit(fn () => ProductStockBecameAvailable::dispatch($pid, $availableAfter, 'receipt:'.$receipt->receipt_number));
                }
            }

            $receipt->update(['total_cost' => $totalCost]);

            $this->auditLogger->log('inventory.receipt_created', 'inventory', $actor, InventoryReceipt::class, $receipt->id, null, [
                'receipt_number' => $receipt->receipt_number,
                'total_cost' => $totalCost,
                'line_count' => count($items),
            ]);

            return $receipt->load('items');
        });
    }

    /**
     * Manual Inventory Adjustment enforcing `on_hand + delta >= reserved`.
     */
    public function adjustStock(
        Product $product,
        int $deltaOnHand,
        string $reason,
        ?User $actor = null,
        ?string $binLocation = null,
        ?int $lowStockThreshold = null,
    ): InventoryBalance {
        return DB::transaction(function () use ($product, $deltaOnHand, $reason, $actor, $binLocation, $lowStockThreshold): InventoryBalance {
            /** @var InventoryBalance $balance */
            $balance = InventoryBalance::query()
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldOnHand = (int) $balance->on_hand;
            $availableBefore = max(0, $oldOnHand - (int) $balance->reserved);
            $newOnHand = $oldOnHand + $deltaOnHand;

            if ($newOnHand < (int) $balance->reserved) {
                throw ValidationException::withMessages([
                    'delta_on_hand' => "Không thể giảm tồn vật lý xuống {$newOnHand} vì đang có {$balance->reserved} sản phẩm giữ chỗ cho đơn chờ.",
                ]);
            }

            $balance->on_hand = $newOnHand;
            if ($binLocation !== null) {
                $balance->bin_location = trim($binLocation);
            }
            if ($lowStockThreshold !== null && $lowStockThreshold >= 0) {
                $balance->low_stock_threshold = $lowStockThreshold;
            }
            $balance->last_counted_at = now();
            $balance->save();

            if ($deltaOnHand !== 0) {
                StockLedger::create([
                    'product_id' => $product->id,
                    'movement_type' => StockMovementType::Adjustment,
                    'delta_on_hand' => $deltaOnHand,
                    'delta_reserved' => 0,
                    'balance_on_hand_after' => $newOnHand,
                    'balance_reserved_after' => (int) $balance->reserved,
                    'reference_type' => 'manual',
                    'reference_id' => $balance->id,
                    'actor_id' => $actor?->id,
                    'note' => trim($reason),
                ]);
            }

            $this->auditLogger->log('inventory.adjusted', 'inventory', $actor, InventoryBalance::class, $balance->id, [
                'on_hand' => $oldOnHand,
            ], [
                'on_hand' => $newOnHand,
                'delta_on_hand' => $deltaOnHand,
                'reason' => trim($reason),
            ]);

            $availableAfter = max(0, $newOnHand - (int) $balance->reserved);
            if ($availableBefore <= 0 && $availableAfter > 0) {
                $pid = (int) $product->id;
                DB::afterCommit(fn () => ProductStockBecameAvailable::dispatch($pid, $availableAfter, 'adjustment'));
            }

            return $balance->fresh();
        });
    }

    /**
     * Idempotent RMA restock per ADR-0001: adds `quantity` back to `on_hand` at most once
     * using `rma_items.restocked_at` + unique `stock_ledger.idempotency_guard_key`.
     */
    public function restockFromRmaItem(RmaItem $rmaItem, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($rmaItem, $actor): bool {
            /** @var RmaItem $lockedItem */
            $lockedItem = RmaItem::query()->whereKey($rmaItem->id)->lockForUpdate()->firstOrFail();

            if (! $lockedItem->restockable || $lockedItem->restocked_at !== null) {
                return false;
            }

            /** @var InventoryBalance $balance */
            $balance = InventoryBalance::query()
                ->where('product_id', $lockedItem->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            $availableBefore = max(0, (int) $balance->on_hand - (int) $balance->reserved);
            $qty = (int) $lockedItem->quantity;

            $balance->on_hand = (int) $balance->on_hand + $qty;
            $balance->save();

            $lockedItem->forceFill(['restocked_at' => now()])->save();

            StockLedger::create([
                'product_id' => $lockedItem->product_id,
                'movement_type' => StockMovementType::RmaRestock,
                'delta_on_hand' => $qty,
                'delta_reserved' => 0,
                'balance_on_hand_after' => (int) $balance->on_hand,
                'balance_reserved_after' => (int) $balance->reserved,
                'reference_type' => 'rma',
                'reference_id' => $lockedItem->rma_id,
                'idempotency_guard_key' => "rma_restock:{$lockedItem->rma_id}:{$lockedItem->id}",
                'actor_id' => $actor?->id,
                'note' => "Nhập hoàn kho từ RMA #{$lockedItem->rma_id}",
            ]);

            $this->auditLogger->log('inventory.rma_restocked', 'inventory', $actor, RmaItem::class, $lockedItem->id, null, [
                'rma_id' => $lockedItem->rma_id,
                'product_id' => $lockedItem->product_id,
                'quantity' => $qty,
            ]);

            $availableAfter = max(0, (int) $balance->on_hand - (int) $balance->reserved);
            if ($availableBefore <= 0 && $availableAfter > 0) {
                $pid = (int) $lockedItem->product_id;
                DB::afterCommit(fn () => ProductStockBecameAvailable::dispatch($pid, $availableAfter, 'rma_restock:'.$lockedItem->rma_id));
            }

            return true;
        });
    }
}
