<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Models\CreditAccount;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PoCreditTransaction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase Order (PO) & B2B / HUIT Lab Credit Limit Service (P6-09).
 *
 * Policy invariant:
 * - Default credit limit is 0.00 until an Admin explicitly approves & activates `credit_accounts`.
 * - Never auto-grants credit; never fakes external financial settlement.
 * - Credit holds, releases, and postpaid settlements lock `credit_accounts` with `FOR UPDATE`
 *   and append immutable `po_credit_transactions` ledger rows to prevent double-debit/double-release.
 */
class PoCreditService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Evaluate whether a user is eligible to place a PO order for `$orderTotal`.
     *
     * @return array{eligible: bool, reason: ?string, account: ?CreditAccount}
     */
    public function checkEligibility(?User $user, string $orderTotal): array
    {
        if (! (bool) config('commerce.po_enabled', true)) {
            return ['eligible' => false, 'reason' => 'Tính năng đặt hàng theo PO hiện đang tắt bởi cấu hình hệ thống.', 'account' => null];
        }

        if (! $user) {
            return ['eligible' => false, 'reason' => 'Đặt hàng theo PO chỉ dành cho tài khoản B2B hoặc Lab HUIT đã đăng nhập và được duyệt hạn mức.', 'account' => null];
        }

        $isVerifiedB2b = $user->account_type === 'b2b' && $user->b2b_verified_at !== null;
        $isVerifiedHuit = $user->account_type === 'huit_student' && $user->huit_verified_at !== null;

        if (! $isVerifiedB2b && ! $isVerifiedHuit) {
            return ['eligible' => false, 'reason' => 'Tài khoản cần được xác minh Doanh nghiệp B2B hoặc Phòng Lab HUIT trước khi đặt hàng theo PO.', 'account' => null];
        }

        $account = $user->creditAccount()->first();
        if (! $account || $account->status !== 'active' || bccomp((string) $account->credit_limit, '0.00', 2) <= 0) {
            return ['eligible' => false, 'reason' => 'Tài khoản chưa được quản trị viên duyệt hạn mức công nợ PO (mặc định 0 VND).', 'account' => $account];
        }

        $available = $account->availableCredit();
        if (bccomp($available, $orderTotal, 2) < 0) {
            return [
                'eligible' => false,
                'reason' => "Hạn mức công nợ khả dụng ({$available} VND) không đủ cho tổng đơn ({$orderTotal} VND).",
                'account' => $account,
            ];
        }

        return ['eligible' => true, 'reason' => null, 'account' => $account];
    }

    /**
     * Lock `credit_accounts` `FOR UPDATE` inside an active checkout transaction and reserve credit.
     */
    public function holdCreditForOrder(User $user, Order $order, string $amount): CreditAccount
    {
        $isVerifiedB2b = $user->account_type === 'b2b' && $user->b2b_verified_at !== null;
        $isVerifiedHuit = $user->account_type === 'huit_student' && $user->huit_verified_at !== null;
        if (! $isVerifiedB2b && ! $isVerifiedHuit) {
            throw ValidationException::withMessages([
                'payment_method' => 'Tài khoản chưa được xác minh B2B / Phòng Lab HUIT để sử dụng PO.',
            ]);
        }

        /** @var ?CreditAccount $account */
        $account = CreditAccount::query()
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if (! $account || $account->status !== 'active' || bccomp((string) $account->credit_limit, '0.00', 2) <= 0) {
            throw ValidationException::withMessages([
                'payment_method' => 'Tài khoản chưa có hạn mức công nợ PO đang hoạt động (mặc định 0 VND cho tới khi Admin duyệt).',
            ]);
        }

        $available = $account->availableCredit();
        if (bccomp($available, $amount, 2) < 0) {
            throw ValidationException::withMessages([
                'payment_method' => "Hạn mức công nợ khả dụng ({$available} VND) không đủ cho đơn PO ({$amount} VND).",
            ]);
        }

        $newUsed = bcadd((string) $account->credit_used, $amount, 2);
        $account->forceFill(['credit_used' => $newUsed])->save();

        PoCreditTransaction::create([
            'credit_account_id' => $account->id,
            'order_id' => $order->id,
            'transaction_type' => 'po_hold',
            'amount' => $amount,
            'balance_after' => $newUsed,
            'actor_id' => $user->id,
            'note' => "Giữ hạn mức công nợ cho đơn PO {$order->order_code} (PO# {$order->po_number})",
        ]);

        return $account;
    }

    /**
     * Admin approves a `pending_po_approval` order (requires `orders.approve_po`).
     * Does NOT double-debit `credit_used` (already held atomically on order creation).
     */
    public function approvePoOrder(Order $order, User $approver, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $approver, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_method !== 'po_credit' || $lockedOrder->status !== OrderStatus::PendingPoApproval) {
                throw ValidationException::withMessages([
                    'order' => "Đơn {$lockedOrder->order_code} không ở trạng thái chờ duyệt PO (pending_po_approval).",
                ]);
            }

            /** @var CreditAccount $account */
            $account = CreditAccount::query()
                ->where('user_id', $lockedOrder->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($account->status !== 'active') {
                throw ValidationException::withMessages([
                    'order' => 'Tài khoản công nợ của khách hàng hiện không còn hoạt động.',
                ]);
            }

            $fromPaymentStatus = (string) $lockedOrder->payment_status;
            $dueDate = now()->addDays(max(1, (int) $account->payment_terms_days))->toDateString();

            $lockedOrder->forceFill([
                'status' => OrderStatus::Confirmed,
                'payment_status' => 'po_approved',
                'po_approved_by' => $approver->id,
                'po_approved_at' => now(),
                'po_due_date' => $dueDate,
            ])->save();

            // Informational invoice ledger entry (credit_used already debited by po_hold — NO double debit)
            PoCreditTransaction::create([
                'credit_account_id' => $account->id,
                'order_id' => $lockedOrder->id,
                'transaction_type' => 'po_invoice',
                'amount' => '0.00',
                'balance_after' => (string) $account->credit_used,
                'actor_id' => $approver->id,
                'note' => trim("Duyệt PO {$lockedOrder->po_number}, hạn thanh toán {$dueDate}. ".($note ?? '')),
            ]);

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => OrderStatus::PendingPoApproval->value,
                'to_status' => OrderStatus::Confirmed->value,
                'from_payment_status' => $fromPaymentStatus,
                'to_payment_status' => 'po_approved',
                'changed_by' => $approver->id,
                'actor_type' => 'admin',
                'reason' => $note ?: "Đã duyệt đơn PO {$lockedOrder->po_number} (hạn công nợ {$dueDate}).",
            ]);

            $this->auditLogger->log('po.approved', 'orders', $approver, Order::class, $lockedOrder->id, [
                'status' => OrderStatus::PendingPoApproval->value,
                'payment_status' => $fromPaymentStatus,
            ], [
                'status' => OrderStatus::Confirmed->value,
                'payment_status' => 'po_approved',
                'po_due_date' => $dueDate,
            ]);

            return $lockedOrder->fresh(['items', 'statusHistory', 'reservations']);
        });
    }

    /**
     * Admin rejects a `pending_po_approval` order: cancels order, releases stock reservation
     * AND releases held credit exactly once.
     */
    public function rejectPoOrder(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_method !== 'po_credit' || $lockedOrder->status !== OrderStatus::PendingPoApproval) {
                throw ValidationException::withMessages([
                    'order' => "Đơn {$lockedOrder->order_code} không ở trạng thái chờ duyệt PO để từ chối.",
                ]);
            }

            $fromPayStatus = (string) $lockedOrder->payment_status;

            $this->inventoryService->releaseForOrder($lockedOrder, 'po_rejected', $actor);
            $this->releaseCreditForOrder($lockedOrder, 'po_rejected: '.$reason, $actor);

            $lockedOrder->forceFill([
                'status' => OrderStatus::Cancelled,
                'payment_status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            OrderStatusHistory::create([
                'order_id' => $lockedOrder->id,
                'from_status' => OrderStatus::PendingPoApproval->value,
                'to_status' => OrderStatus::Cancelled->value,
                'from_payment_status' => $fromPayStatus,
                'to_payment_status' => 'cancelled',
                'changed_by' => $actor->id,
                'actor_type' => 'admin',
                'reason' => 'Từ chối PO: '.trim($reason),
            ]);

            $this->auditLogger->log('po.rejected', 'orders', $actor, Order::class, $lockedOrder->id, [
                'status' => OrderStatus::PendingPoApproval->value,
            ], [
                'status' => OrderStatus::Cancelled->value,
                'reason' => trim($reason),
            ]);

            return $lockedOrder->fresh(['items', 'statusHistory', 'reservations']);
        });
    }

    /**
     * Idempotently release ONLY the remaining unsettled held PO credit for a cancelled/rejected order.
     * Example: Hold 1,000,000 -> Settled 200,000 -> Cancel before dispatch:
     * - Releases exactly 800,000 of remaining credit_used ONCE.
     * - Marks order `payment_status = refund_pending` separately for the 200,000 already paid.
     * - Repeated calls see unsettledHeld == 0 and safely return false.
     */
    public function releaseCreditForOrder(Order $order, string $reason, ?User $actor = null): bool
    {
        if ($order->payment_method !== 'po_credit' || $order->user_id === null) {
            return false;
        }

        return DB::transaction(function () use ($order, $reason, $actor): bool {
            /** @var ?CreditAccount $account */
            $account = CreditAccount::query()
                ->where('user_id', $order->user_id)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                return false;
            }

            $txRows = PoCreditTransaction::query()
                ->where('credit_account_id', $account->id)
                ->where('order_id', $order->id)
                ->get();

            $heldTotal = '0.00';
            $releasedTotal = '0.00';
            $settledTotal = '0.00';

            foreach ($txRows as $tx) {
                $absAmount = ltrim((string) $tx->amount, '-');
                if ($tx->transaction_type === 'po_hold') {
                    $heldTotal = bcadd($heldTotal, $absAmount, 2);
                } elseif ($tx->transaction_type === 'po_release') {
                    $releasedTotal = bcadd($releasedTotal, $absAmount, 2);
                } elseif ($tx->transaction_type === 'payment_settled') {
                    $settledTotal = bcadd($settledTotal, $absAmount, 2);
                }
            }

            if (bccomp($heldTotal, '0.00', 2) <= 0) {
                return false;
            }

            $unsettledHeld = bcsub(bcsub($heldTotal, $releasedTotal, 2), $settledTotal, 2);
            $didReleaseCredit = false;

            if (bccomp($unsettledHeld, '0.00', 2) > 0) {
                $newUsed = bcsub((string) $account->credit_used, $unsettledHeld, 2);
                if (bccomp($newUsed, '0.00', 2) < 0) {
                    $newUsed = '0.00';
                }

                $account->forceFill(['credit_used' => $newUsed])->save();

                PoCreditTransaction::create([
                    'credit_account_id' => $account->id,
                    'order_id' => $order->id,
                    'transaction_type' => 'po_release',
                    'amount' => '-'.$unsettledHeld,
                    'balance_after' => $newUsed,
                    'actor_id' => $actor?->id,
                    'note' => "Giải phóng hạn mức công nợ PO chưa tất toán ({$unsettledHeld} VND, lý do: {$reason}) cho đơn {$order->order_code}",
                ]);
                $didReleaseCredit = true;
            }

            // Even when full PO was already settled (unsettledHeld == 0), cancelling before dispatch
            // MUST move the paid portion into `refund_pending` (idempotently).
            if (bccomp($settledTotal, '0.00', 2) > 0) {
                $currentPaymentStatus = (string) Order::query()->whereKey($order->id)->value('payment_status');
                if (! in_array($currentPaymentStatus, ['refund_pending', 'refunded'], true)) {
                    Order::query()->whereKey($order->id)->update(['payment_status' => 'refund_pending']);

                    $this->auditLogger->log('po.cancel_requires_refund_of_settled_amount', 'orders', $actor, Order::class, $order->id, null, [
                        'released_unsettled_credit' => bccomp($unsettledHeld, '0.00', 2) > 0 ? $unsettledHeld : '0.00',
                        'settled_amount_pending_refund' => $settledTotal,
                        'reason' => $reason,
                    ]);
                }
            }

            return $didReleaseCredit;
        });
    }

    /**
     * Record postpaid PO settlement (partial or full) without double-debiting.
     */
    public function settlePoOrder(Order $order, User $actor, string $amount, ?string $note = null): Order
    {
        if (! is_numeric($amount) || bccomp($amount, '0.00', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'Số tiền tất toán công nợ PO phải > 0.']);
        }

        return DB::transaction(function () use ($order, $actor, $amount, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_method !== 'po_credit' || in_array($lockedOrder->status, [OrderStatus::Cancelled, OrderStatus::Expired, OrderStatus::PendingPoApproval], true)) {
                throw ValidationException::withMessages(['order' => 'Đơn hàng không đủ điều kiện tất toán công nợ PO.']);
            }

            /** @var CreditAccount $account */
            $account = CreditAccount::query()
                ->where('user_id', $lockedOrder->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $settledSoFar = '0.00';
            foreach (PoCreditTransaction::where('credit_account_id', $account->id)->where('order_id', $lockedOrder->id)->where('transaction_type', 'payment_settled')->get() as $tx) {
                $settledSoFar = bcadd($settledSoFar, ltrim((string) $tx->amount, '-'), 2);
            }

            $remaining = bcsub((string) $lockedOrder->grand_total, $settledSoFar, 2);
            if (bccomp($amount, $remaining, 2) > 0) {
                throw ValidationException::withMessages([
                    'amount' => "Số tiền tất toán ({$amount} VND) vượt quá công nợ còn lại ({$remaining} VND).",
                ]);
            }

            $newUsed = bcsub((string) $account->credit_used, $amount, 2);
            if (bccomp($newUsed, '0.00', 2) < 0) {
                $newUsed = '0.00';
            }
            $account->forceFill(['credit_used' => $newUsed])->save();

            PoCreditTransaction::create([
                'credit_account_id' => $account->id,
                'order_id' => $lockedOrder->id,
                'transaction_type' => 'payment_settled',
                'amount' => '-'.$amount,
                'balance_after' => $newUsed,
                'actor_id' => $actor->id,
                'note' => trim("Tất toán công nợ PO đơn {$lockedOrder->order_code}. ".($note ?? '')),
            ]);

            $totalSettledAfter = bcadd($settledSoFar, $amount, 2);
            if (bccomp($totalSettledAfter, (string) $lockedOrder->grand_total, 2) >= 0) {
                $lockedOrder->forceFill([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ])->save();
            }

            $this->auditLogger->log('po.settled', 'orders', $actor, Order::class, $lockedOrder->id, null, [
                'settled_amount' => $amount,
                'total_settled' => $totalSettledAfter,
                'credit_used_after' => $newUsed,
            ]);

            return $lockedOrder->fresh(['items', 'statusHistory']);
        });
    }
}
