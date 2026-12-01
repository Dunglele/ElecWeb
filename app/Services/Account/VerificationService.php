<?php

namespace App\Services\Account;

use App\Models\User;
use App\Models\UserVerification;
use Illuminate\Http\UploadedFile;

class VerificationService
{
    /**
     * Submit a HUIT or B2B verification request.
     * Per external adapter safety rules (design.md / KE_HOACH_TRIEN_KHAI.md §3.4):
     * NEVER auto-approves in mock/local mode; always creates a `pending` record awaiting admin review.
     */
    public function submit(
        User $user,
        string $rawType,
        string $identifier,
        ?string $organizationName,
        ?UploadedFile $documentFile
    ): UserVerification {
        $normalizedType = match ($rawType) {
            'huit_student', 'huit_card' => 'huit_card',
            'huit_email' => 'huit_email',
            'b2b', 'b2b_business' => 'b2b_business',
            default => 'huit_card',
        };

        $documentPath = null;
        if ($documentFile !== null) {
            $documentPath = $documentFile->store('verifications/user-'.$user->id, 'local');
        }

        $isHuitEmail = str_ends_with(strtolower((string) $user->email), '@huit.edu.vn');

        if ($normalizedType === 'b2b_business') {
            $user->forceFill([
                'tax_code' => $identifier,
                'company_name' => $organizationName ?: $user->company_name,
            ])->save();
        } else {
            $user->forceFill([
                'student_or_staff_code' => $identifier,
                'faculty_or_lab' => $organizationName ?: $user->faculty_or_lab,
            ])->save();
        }

        return UserVerification::create([
            'user_id' => $user->id,
            'verification_type' => $normalizedType,
            'status' => 'pending',
            'submitted_identifier' => $identifier,
            'document_path' => $documentPath,
            'metadata_json' => [
                'organization_name' => $organizationName,
                'huit_domain_detected' => $isHuitEmail,
                'adapter_mode' => 'MOCK_MANUAL_REVIEW',
                'notice' => '[MOCK] Chưa kết nối SSO/API xác minh trường; yêu cầu duyệt thủ công bởi Admin.',
            ],
        ]);
    }
}
