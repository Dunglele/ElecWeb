<?php

namespace App\Services\Backoffice;

use App\Models\CreditAccount;
use App\Models\User;
use App\Models\UserVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerVerificationAdminService
{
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
}
