<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\StockReservation;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\InventoryService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function resolveGateway(string $gatewayCode): PaymentGatewayInterface
    {
        return match (strtolower(trim($gatewayCode))) {
            'vietqr' => new VietQrGateway,
            'vnpay' => new VnpayGateway,
            'momo' => new MomoGateway,
            'cod' => new CodGateway,
            default => throw new InvalidArgumentException("Cổng thanh toán không hỗ trợ: {$gatewayCode}"),
        };
    }

    /**
     * Initiate or retry a payment attempt for an order.
     * Generating QR/payment instructions NEVER marks an order as paid.
     *
     * @return array{payment: Payment, payment_data: array<string, mixed>, is_mock: bool}
     */
    public function initiatePayment(Order $order, string $gatewayCode): array
    {
        $gateway = $this->resolveGateway($gatewayCode);
        $isCod = $gateway->code() === 'cod';
        $expiresAt = $isCod ? null : ($order->payment_expires_at ?? now()->addMinutes((int) config('commerce.reservation_ttl_minutes', 15)));

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => $gateway->code(),
            'status' => $isCod ? PaymentStatus::Initiated : PaymentStatus::PendingVerification,
            'amount' => $order->grand_total,
            'currency' => $order->currency,
            'idempotency_key' => 'pay-init-'.$order->id.'-'.Str::lower(Str::random(16)),
            'transfer_reference' => 'ELECWEB HUIT '.$order->order_code,
            'signature_verified' => false,
            'is_mock' => $gateway->isMock(),
            'expires_at' => $expiresAt,
        ]);

        $paymentData = $gateway->initiate($order, $payment);

        $payment->forceFill([
            'qr_payload' => $paymentData['qr_url'] ?? null,
            'transfer_reference' => $paymentData['transfer_reference'] ?? $payment->transfer_reference,
            'raw_request_json' => $paymentData,
        ])->save();

        return [
            'payment' => $payment,
            'payment_data' => $paymentData,
            'is_mock' => $gateway->isMock(),
        ];
    }

    /**
     * Verified payment callback/webhook handler per ADR-0001 & ADR-0002:
     * - Verifies HMAC signature, exact DECIMAL amount, currency, order code, and unique gateway_transaction_id.
     * - Locks `orders` row FIRST (`FOR UPDATE`) to serialize deterministically with expiration job.
     * - Late payment after expiry/cancel NEVER resurrects order or recreates reservation; records `late_exception`.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, order_code: string, order_status: string, payment_status: string, exception_code: ?string}
     */
    public function handleWebhook(string $gatewayCode, array $payload, string $signature): array
    {
        $gateway = $this->resolveGateway($gatewayCode);

        if (! $gateway->verifySignature($payload, $signature)) {
            $this->auditLogger->log('payment.webhook_invalid_signature', 'payments', null, null, null, null, [
                'gateway' => $gateway->code(),
                'order_code' => $payload['order_code'] ?? null,
            ]);

            throw new PaymentWebhookException('Chữ ký webhook không hợp lệ.', 403);
        }

        $orderCode = trim((string) ($payload['order_code'] ?? ''));
        $gatewayTxId = trim((string) ($payload['gateway_transaction_id'] ?? ''));
        $amount = trim((string) ($payload['amount'] ?? ''));
        $currency = strtoupper(trim((string) ($payload['currency'] ?? '')));
        $eventStatus = strtolower(trim((string) ($payload['status'] ?? '')));

        if ($orderCode === '' || $gatewayTxId === '' || ! is_numeric($amount) || $currency === '' || ! in_array($eventStatus, ['succeeded', 'failed', 'cancelled'], true)) {
            throw new PaymentWebhookException('Payload webhook thiếu trường bắt buộc hoặc không hợp lệ.', 422);
        }

        return DB::transaction(function () use ($gateway, $orderCode, $gatewayTxId, $amount, $currency, $eventStatus, $payload): array {
            // Deterministic lock order: lock Order FIRST so concurrent webhook vs expiration job serialize cleanly.
            /** @var ?Order $order */
            $order = Order::query()
                ->where('order_code', $orderCode)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                throw new PaymentWebhookException("Không tìm thấy đơn hàng '{$orderCode}'.", 404);
            }

            // Idempotent replay check by unique (gateway, gateway_transaction_id)
            $existingByTx = Payment::query()
                ->where('gateway', $gateway->code())
                ->where('gateway_transaction_id', $gatewayTxId)
                ->lockForUpdate()
                ->first();

            if ($existingByTx !== null) {
                $ordStatus = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;
                $payStatus = $existingByTx->status instanceof PaymentStatus ? $existingByTx->status->value : (string) $existingByTx->status;

                return [
                    'status' => 'already_processed',
                    'order_code' => $order->order_code,
                    'order_status' => $ordStatus,
                    'payment_status' => $payStatus,
                    'exception_code' => $existingByTx->exception_code,
                ];
            }

            // Verify exact currency and exact DECIMAL amount
            if ($currency !== strtoupper((string) $order->currency)) {
                $this->auditLogger->log('payment.webhook_currency_mismatch', 'payments', null, Order::class, $order->id, null, [
                    'expected' => $order->currency,
                    'received' => $currency,
                    'gateway_transaction_id' => $gatewayTxId,
                ]);
                throw new PaymentWebhookException('Tiền tệ giao dịch không khớp đơn hàng.', 422);
            }

            if (bccomp($amount, (string) $order->grand_total, 2) !== 0) {
                $this->auditLogger->log('payment.webhook_amount_mismatch', 'payments', null, Order::class, $order->id, null, [
                    'expected' => (string) $order->grand_total,
                    'received' => $amount,
                    'gateway_transaction_id' => $gatewayTxId,
                ]);
                throw new PaymentWebhookException('Số tiền thanh toán không khớp giá trị đơn hàng.', 422);
            }

            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->where('gateway', $gateway->code())
                ->whereNull('gateway_transaction_id')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'gateway' => $gateway->code(),
                    'status' => PaymentStatus::PendingVerification,
                    'amount' => $order->grand_total,
                    'currency' => $order->currency,
                    'is_mock' => $gateway->isMock(),
                ]);
            }

            $currentOrderStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::from((string) $order->status);
            $currentPayStatus = $payment->status instanceof PaymentStatus
                ? $payment->status
                : PaymentStatus::from((string) $payment->status);

            // Handle failed/cancelled callbacks
            if (in_array($eventStatus, ['failed', 'cancelled'], true)) {
                $targetPay = $eventStatus === 'failed' ? PaymentStatus::Failed : PaymentStatus::Cancelled;
                if ($currentPayStatus->canTransitionTo($targetPay)) {
                    $payment->forceFill([
                        'status' => $targetPay,
                        'gateway_transaction_id' => $gatewayTxId,
                        'signature_verified' => true,
                        'raw_callback_json' => $payload,
                    ])->save();
                }

                if ($currentOrderStatus === OrderStatus::PendingPayment) {
                    $order->forceFill(['payment_status' => 'failed'])->save();
                }

                $this->auditLogger->log('payment.webhook_'.$eventStatus, 'payments', null, Order::class, $order->id, null, [
                    'gateway' => $gateway->code(),
                    'gateway_transaction_id' => $gatewayTxId,
                ]);

                return [
                    'status' => $eventStatus,
                    'order_code' => $order->order_code,
                    'order_status' => $currentOrderStatus->value,
                    'payment_status' => $targetPay->value,
                    'exception_code' => null,
                ];
            }

            // Event status === 'succeeded':
            // Case A: Late payment arriving after order expired or cancelled (or lost race with expiration job)
            if (in_array($currentOrderStatus, [OrderStatus::Expired, OrderStatus::Cancelled], true)) {
                if (! $currentPayStatus->canTransitionTo(PaymentStatus::LateException)) {
                    throw new PaymentWebhookException("Không thể chuyển giao dịch từ '{$currentPayStatus->value}' sang late_exception.", 409);
                }

                $exceptionCode = 'LATE_PAYMENT_AFTER_TERMINAL_ORDER';
                $fromOrderPaymentStatus = (string) $order->payment_status;

                $payment->forceFill([
                    'status' => PaymentStatus::LateException,
                    'gateway_transaction_id' => $gatewayTxId,
                    'signature_verified' => true,
                    'exception_code' => $exceptionCode,
                    'raw_callback_json' => $payload,
                    'paid_at' => now(),
                ])->save();

                // NEVER resurrect order status or recreate stock reservations!
                $order->forceFill([
                    'payment_status' => 'late_exception',
                ])->save();

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => $currentOrderStatus->value,
                    'to_status' => $currentOrderStatus->value,
                    'from_payment_status' => $fromOrderPaymentStatus,
                    'to_payment_status' => 'late_exception',
                    'actor_type' => 'webhook',
                    'reason' => 'Thanh toán hợp lệ đến sau khi đơn đã hết hạn/hủy — chuyển luồng ngoại lệ hoàn tiền theo ADR-0001.',
                    'metadata_json' => [
                        'gateway' => $gateway->code(),
                        'gateway_transaction_id' => $gatewayTxId,
                        'exception_code' => $exceptionCode,
                    ],
                ]);

                $this->auditLogger->log('payment.late_exception', 'payments', null, Order::class, $order->id, [
                    'order_status' => $currentOrderStatus->value,
                    'payment_status' => $fromOrderPaymentStatus,
                ], [
                    'order_status' => $currentOrderStatus->value,
                    'payment_status' => 'late_exception',
                    'gateway_transaction_id' => $gatewayTxId,
                    'exception_code' => $exceptionCode,
                ]);

                return [
                    'status' => 'late_exception',
                    'order_code' => $order->order_code,
                    'order_status' => $currentOrderStatus->value,
                    'payment_status' => PaymentStatus::LateException->value,
                    'exception_code' => $exceptionCode,
                ];
            }

            // Case B: Normal settlement on PendingPayment order
            if ($currentOrderStatus === OrderStatus::PendingPayment) {
                $fromPayStatus = (string) $order->payment_status;

                $payment->forceFill([
                    'status' => PaymentStatus::Succeeded,
                    'gateway_transaction_id' => $gatewayTxId,
                    'signature_verified' => true,
                    'raw_callback_json' => $payload,
                    'paid_at' => now(),
                ])->save();

                $order->forceFill([
                    'status' => OrderStatus::Confirmed,
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ])->save();

                // Keep reservations active and clear payment expiry
                StockReservation::query()
                    ->where('order_id', $order->id)
                    ->where('status', 'active')
                    ->update(['expires_at' => null]);

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => OrderStatus::PendingPayment->value,
                    'to_status' => OrderStatus::Confirmed->value,
                    'from_payment_status' => $fromPayStatus,
                    'to_payment_status' => 'paid',
                    'actor_type' => 'webhook',
                    'reason' => "Xác nhận thanh toán hợp lệ qua {$gateway->code()} ({$gatewayTxId}).",
                ]);

                $this->auditLogger->log('payment.webhook_succeeded', 'payments', null, Order::class, $order->id, [
                    'status' => OrderStatus::PendingPayment->value,
                ], [
                    'status' => OrderStatus::Confirmed->value,
                    'gateway_transaction_id' => $gatewayTxId,
                ]);

                return [
                    'status' => 'succeeded',
                    'order_code' => $order->order_code,
                    'order_status' => OrderStatus::Confirmed->value,
                    'payment_status' => PaymentStatus::Succeeded->value,
                    'exception_code' => null,
                ];
            }

            // Case C: Duplicate / overpayment callback with a NEW gateway_transaction_id on an already confirmed/paid order.
            // NEVER silently drop real settled funds: append a LateException payment record for refund reconciliation
            // while keeping the fulfilled order status and stock completely untouched.
            $duplicateCode = 'DUPLICATE_PAYMENT_ON_PAID_ORDER';
            Payment::create([
                'order_id' => $order->id,
                'gateway' => $gateway->code(),
                'status' => PaymentStatus::LateException,
                'amount' => $amount,
                'currency' => $currency,
                'gateway_transaction_id' => $gatewayTxId,
                'signature_verified' => true,
                'is_mock' => $gateway->isMock(),
                'exception_code' => $duplicateCode,
                'raw_callback_json' => $payload,
                'paid_at' => now(),
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => $currentOrderStatus->value,
                'to_status' => $currentOrderStatus->value,
                'from_payment_status' => (string) $order->payment_status,
                'to_payment_status' => (string) $order->payment_status,
                'actor_type' => 'webhook',
                'reason' => "Ghi nhận giao dịch thu dư/trùng mã mới ({$gatewayTxId}) trên đơn đã xác nhận — đưa vào hàng đợi hoàn tiền.",
                'metadata_json' => [
                    'gateway' => $gateway->code(),
                    'gateway_transaction_id' => $gatewayTxId,
                    'amount' => $amount,
                    'exception_code' => $duplicateCode,
                ],
            ]);

            $this->auditLogger->log('payment.duplicate_overpayment_exception', 'payments', null, Order::class, $order->id, null, [
                'gateway' => $gateway->code(),
                'gateway_transaction_id' => $gatewayTxId,
                'amount' => $amount,
                'exception_code' => $duplicateCode,
            ]);

            return [
                'status' => 'duplicate_payment_exception',
                'order_code' => $order->order_code,
                'order_status' => $currentOrderStatus->value,
                'payment_status' => PaymentStatus::LateException->value,
                'exception_code' => $duplicateCode,
            ];
        });
    }

    /**
     * Expire unpaid pending_payment orders past `payment_expires_at` and release unshipped reservations.
     * Uses identical lock order (`orders FOR UPDATE` first) to serialize cleanly against payment webhooks.
     */
    public function expirePendingOrders(?CarbonInterface $asOf = null): int
    {
        $cutoff = $asOf ?? now();

        $candidateIds = Order::query()
            ->where('status', OrderStatus::PendingPayment->value)
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', $cutoff)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $expiredCount = 0;

        foreach ($candidateIds as $orderId) {
            $didExpire = DB::transaction(function () use ($orderId, $cutoff): bool {
                /** @var ?Order $order */
                $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
                if (! $order) {
                    return false;
                }

                $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
                if ($status !== OrderStatus::PendingPayment || $order->payment_expires_at === null || $order->payment_expires_at->gt($cutoff)) {
                    return false;
                }

                $fromPayStatus = (string) $order->payment_status;

                $this->inventoryService->releaseForOrder($order, 'expired');

                Payment::query()
                    ->where('order_id', $order->id)
                    ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::PendingVerification->value])
                    ->update(['status' => PaymentStatus::Expired->value]);

                $order->forceFill([
                    'status' => OrderStatus::Expired,
                    'payment_status' => 'expired',
                    'expired_at' => now(),
                ])->save();

                OrderStatusHistory::create([
                    'order_id' => $order->id,
                    'from_status' => OrderStatus::PendingPayment->value,
                    'to_status' => OrderStatus::Expired->value,
                    'from_payment_status' => $fromPayStatus,
                    'to_payment_status' => 'expired',
                    'actor_type' => 'scheduler',
                    'reason' => 'Đơn hàng quá thời hạn thanh toán — tự động giải phóng tồn kho giữ chỗ.',
                ]);

                $this->auditLogger->log('order.expired', 'orders', null, Order::class, $order->id, [
                    'status' => OrderStatus::PendingPayment->value,
                ], [
                    'status' => OrderStatus::Expired->value,
                ]);

                return true;
            });

            if ($didExpire) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }
}
