<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Checkout\PoCreditService;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderTransitionService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly PoCreditService $poCreditService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function cancelOrder(Order $order, ?User $actor = null, ?string $reason = null, string $actorType = 'customer'): Order
    {
        return $this->transition(
            order: $order,
            targetStatus: OrderStatus::Cancelled,
            actor: $actor,
            trackingNumber: null,
            note: $reason ?: 'Hủy đơn hàng trước khi xuất kho.',
            actorType: $actorType,
        );
    }

    public function transition(
        Order $order,
        OrderStatus $targetStatus,
        ?User $actor = null,
        ?string $trackingNumber = null,
        ?string $note = null,
        string $actorType = 'admin',
        ?string $carrierName = null,
    ): Order {
        return DB::transaction(function () use ($order, $targetStatus, $actor, $trackingNumber, $note, $actorType, $carrierName): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $currentStatus = $lockedOrder->status instanceof OrderStatus
                ? $lockedOrder->status
                : OrderStatus::from((string) $lockedOrder->status);

            if (! $currentStatus->canTransitionTo($targetStatus)) {
                throw ValidationException::withMessages([
                    'status' => "Không thể chuyển đơn {$lockedOrder->order_code} từ '{$currentStatus->value}' sang '{$targetStatus->value}'.",
                ]);
            }

            // Supervisor security guard: financial transitions MUST NOT bypass dedicated services/permissions.
            if ($currentStatus === OrderStatus::PendingPoApproval && $targetStatus === OrderStatus::Confirmed) {
                throw ValidationException::withMessages([
                    'status' => 'Đơn PO (pending_po_approval) bắt buộc phải duyệt qua PoCreditService (POST /admin/orders/{id}/po/approve) với quyền orders.approve_po.',
                ]);
            }

            if ($currentStatus === OrderStatus::PendingPayment && $targetStatus === OrderStatus::Confirmed) {
                throw ValidationException::withMessages([
                    'status' => 'Đơn thanh toán trực tuyến chưa thu tiền (pending_payment) chỉ được xác nhận qua callback thanh toán đã xác thực chữ ký HMAC.',
                ]);
            }

            if ($targetStatus === OrderStatus::Refunded) {
                throw ValidationException::withMessages([
                    'status' => 'Trạng thái hoàn tiền toàn phần (refunded) phải đi qua quy trình RMA / hoàn tiền kế toán chuyên biệt, không chuyển thủ công từ form trạng thái chung.',
                ]);
            }

            // Carrier shipping requires tracking_number; HUIT pickup packed -> delivered does NOT require external tracking.
            if ($currentStatus === OrderStatus::Packed && $targetStatus === OrderStatus::Delivered && $lockedOrder->requiresExternalTrackingNumber()) {
                throw ValidationException::withMessages([
                    'status' => 'Chỉ đơn nhận trực tiếp tại Quầy HUIT (huit_pickup) mới được chuyển thẳng từ packed sang delivered mà không cần vận đơn ngoài.',
                ]);
            }

            $effectiveTracking = trim((string) ($trackingNumber ?: $lockedOrder->tracking_number ?: ''));
            if ($targetStatus === OrderStatus::Shipped && $lockedOrder->requiresExternalTrackingNumber() && $effectiveTracking === '') {
                throw ValidationException::withMessages([
                    'tracking_number' => 'Bắt buộc nhập mã vận đơn khi bàn giao vận chuyển ngoài.',
                ]);
            }

            $fromPaymentStatus = (string) $lockedOrder->payment_status;
            $newPaymentStatus = $fromPaymentStatus;

            // Stock & PO credit side-effects per ADR-0001 & ADR-0002
            if ($currentStatus === OrderStatus::Packed && in_array($targetStatus, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                $this->inventoryService->dispatchForOrder($lockedOrder, $actor);
            } elseif (in_array($targetStatus, [OrderStatus::Cancelled, OrderStatus::Expired], true)) {
                $this->inventoryService->releaseForOrder($lockedOrder, $targetStatus->value, $actor);
                if ($lockedOrder->payment_method === 'po_credit') {
                    $this->poCreditService->releaseCreditForOrder($lockedOrder, $targetStatus->value, $actor);
                    $lockedOrder->refresh();
                    $newPaymentStatus = (string) $lockedOrder->payment_status;
                }
            }

            $updates = [
                'status' => $targetStatus,
            ];

            if ($effectiveTracking !== '') {
                $updates['tracking_number'] = $effectiveTracking;
            }
            if ($carrierName !== null && trim($carrierName) !== '') {
                $updates['carrier_name'] = trim($carrierName);
            }
            if ($targetStatus === OrderStatus::Shipped) {
                $updates['shipped_at'] = now();
            }
            if ($targetStatus === OrderStatus::Delivered) {
                $updates['delivered_at'] = now();
                if ($lockedOrder->payment_method === 'cod' && $fromPaymentStatus === 'unpaid') {
                    $newPaymentStatus = 'paid';
                    $updates['payment_status'] = 'paid';
                    $updates['paid_at'] = now();
                }
            }
            if ($targetStatus === OrderStatus::Cancelled) {
                $updates['cancelled_at'] = now();
            }
            if ($targetStatus === OrderStatus::Expired) {
                $updates['expired_at'] = now();
            }

            $lockedOrder->forceFill($updates)->save();

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => $currentStatus->value,
                'to_status' => $targetStatus->value,
                'from_payment_status' => $fromPaymentStatus,
                'to_payment_status' => $newPaymentStatus,
                'changed_by' => $actor?->id,
                'actor_type' => $actorType,
                'reason' => $note,
                'metadata_json' => $effectiveTracking !== '' ? ['tracking_number' => $effectiveTracking] : null,
            ]);

            $this->auditLogger->log(
                'order.status_transition',
                'orders',
                $actor,
                Order::class,
                $lockedOrder->id,
                ['status' => $currentStatus->value, 'payment_status' => $fromPaymentStatus],
                ['status' => $targetStatus->value, 'payment_status' => $newPaymentStatus, 'tracking_number' => $effectiveTracking ?: null, 'note' => $note],
            );

            return $lockedOrder->fresh(['items', 'statusHistory', 'payments', 'reservations']);
        });
    }
}
