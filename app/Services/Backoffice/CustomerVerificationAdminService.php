<?php

namespace App\Services\Backoffice;

use App\Models\CreditAccount;
use App\Models\Product;
use App\Models\User;
use App\Models\UserVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CustomerVerificationAdminService
{
    public const MIN_PAYMENT_TERMS_DAYS = 7;

    public const MAX_PAYMENT_TERMS_DAYS = 180;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function approve(UserVerification $verification, User $actor, ?Request $request = null): UserVerification
    {
        return DB::transaction(function () use ($verification, $actor, $request): UserVerification {
            $oldStatus = (string) $verification->status;
            $verification->update([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $customer = $verification->user;
            if ($customer !== null) {
                if ($verification->verification_type === 'b2b_business') {
                    $customer->forceFill([
                        'account_type' => 'b2b',
                        'b2b_verified_at' => now(),
                    ])->save();

                    CreditAccount::firstOrCreate(
                        ['user_id' => $customer->id],
                        [
                            'status' => 'pending',
                            'credit_limit' => '0.00',
                            'credit_used' => '0.00',
                            'payment_terms_days' => 30,
                            'approved_by' => null,
                            'approved_at' => null,
                            'notes' => 'Tạo hồ sơ công nợ mặc định (credit_limit = 0.00) chờ kế toán/admin phê duyệt hạn mức PO.',
                        ]
                    );
                } else {
                    $customer->forceFill([
                        'account_type' => 'huit_student',
                        'huit_verified_at' => now(),
                    ])->save();
                }
            }

            $this->auditLogger->record(
                $actor,
                'customers',
                'verification.approved',
                UserVerification::class,
                (int) $verification->id,
                ['status' => $oldStatus],
                ['status' => 'approved', 'user_id' => $verification->user_id, 'type' => $verification->verification_type],
                $request
            );

            return $verification;
        });
    }

    public function reject(UserVerification $verification, string $reason, User $actor, ?Request $request = null): UserVerification
    {
        $oldStatus = (string) $verification->status;
        $verification->update([
            'status' => 'rejected',
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'rejection_reason' => mb_substr(trim($reason), 0, 500),
        ]);

        $this->auditLogger->record(
            $actor,
            'customers',
            'verification.rejected',
            UserVerification::class,
            (int) $verification->id,
            ['status' => $oldStatus],
            ['status' => 'rejected', 'reason' => $verification->rejection_reason],
            $request
        );

        return $verification;
    }

    /**
     * P6-09 / GĐ7: Manually approve, update, or suspend a verified B2B / HUIT Lab customer's PO credit limit.
     * - Locks `users` and `credit_accounts` `FOR UPDATE` inside a transaction.
     * - Strictly requires verified B2B or verified HUIT account (mirrors Core PoCreditService eligibility).
     * - Validates `credit_limit >= credit_used`, `status` in `pending|active|suspended`, and `payment_terms_days` bounds.
     * - NEVER allows manual mutation of `credit_used` or synthetic payment receipts.
     *
     * @param  array{status: string, credit_limit: string|int|float, payment_terms_days?: ?int, notes?: ?string}  $data
     */
    public function updateCreditAccount(User $customer, array $data, User $actor, ?Request $request = null): CreditAccount
    {
        $newStatus = trim((string) ($data['status'] ?? ''));
        if (! in_array($newStatus, ['pending', 'active', 'suspended'], true)) {
            throw new InvalidArgumentException('Trạng thái hạn mức công nợ chỉ chấp nhận: pending, active hoặc suspended.');
        }

        $rawLimit = $data['credit_limit'] ?? '';
        if (! is_numeric($rawLimit) || bccomp((string) $rawLimit, '0.00', 2) < 0) {
            throw new InvalidArgumentException('Hạn mức tín dụng PO (credit_limit) phải là số >= 0.');
        }
        $newLimit = Product::roundDecimalHalfUp((string) $rawLimit, 2);

        $termsDays = isset($data['payment_terms_days']) && $data['payment_terms_days'] !== '' && $data['payment_terms_days'] !== null
            ? (int) $data['payment_terms_days']
            : null;
        if ($termsDays !== null && ($termsDays < self::MIN_PAYMENT_TERMS_DAYS || $termsDays > self::MAX_PAYMENT_TERMS_DAYS)) {
            throw new InvalidArgumentException('Kỳ hạn thanh toán công nợ (payment_terms_days) phải từ '.self::MIN_PAYMENT_TERMS_DAYS.' đến '.self::MAX_PAYMENT_TERMS_DAYS.' ngày.');
        }

        if ($newStatus === 'active' && bccomp($newLimit, '0.00', 2) <= 0) {
            throw new InvalidArgumentException('Để kích hoạt tài khoản công nợ (status = active), hạn mức tín dụng phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($customer, $newStatus, $newLimit, $termsDays, $data, $actor, $request): CreditAccount {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $isVerifiedB2b = $lockedUser->account_type === 'b2b' && $lockedUser->b2b_verified_at !== null;
            $isVerifiedHuit = $lockedUser->account_type === 'huit_student' && $lockedUser->huit_verified_at !== null;

            if (! $isVerifiedB2b && ! $isVerifiedHuit) {
                throw new InvalidArgumentException('Chỉ tài khoản Doanh nghiệp B2B hoặc Phòng Lab HUIT đã được xác minh mới đủ điều kiện phê duyệt hạn mức PO.');
            }

            /** @var ?CreditAccount $account */
            $account = CreditAccount::query()
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                // Ensure uninitialized accounts start from safe 0.00 pending baseline before applying manual approval
                $account = CreditAccount::create([
                    'user_id' => $lockedUser->id,
                    'status' => 'pending',
                    'credit_limit' => '0.00',
                    'credit_used' => '0.00',
                    'payment_terms_days' => 30,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
            }

            $currentUsed = Product::roundDecimalHalfUp((string) $account->credit_used, 2);
            if (bccomp($newLimit, $currentUsed, 2) < 0) {
                throw new InvalidArgumentException("Hạn mức công nợ mới ({$newLimit} VND) không được nhỏ hơn dư nợ PO đang sử dụng ({$currentUsed} VND).");
            }

            $oldSnapshot = $account->only([
                'status',
                'credit_limit',
                'credit_used',
                'payment_terms_days',
                'approved_by',
                'approved_at',
                'notes',
            ]);

            $payload = [
                'status' => $newStatus,
                'credit_limit' => $newLimit,
                'payment_terms_days' => $termsDays ?? (int) ($account->payment_terms_days ?: 30),
                'notes' => array_key_exists('notes', $data) && $data['notes'] !== null
                    ? mb_substr(trim((string) $data['notes']), 0, 500)
                    : $account->notes,
            ];

            if ($newStatus === 'active') {
                $payload['approved_by'] = $actor->id;
                $payload['approved_at'] = now();
            }

            // Explicitly NEVER touches `credit_used` — managed solely by Core PoCreditService ledger!
            $account->update($payload);
            $account->refresh();

            $this->auditLogger->record(
                $actor,
                'customers',
                'credit_account.updated',
                CreditAccount::class,
                (int) $account->id,
                $oldSnapshot,
                $account->only([
                    'status',
                    'credit_limit',
                    'credit_used',
                    'payment_terms_days',
                    'approved_by',
                    'approved_at',
                    'notes',
                ]),
                $request
            );

            return $account;
        });
    }
}
