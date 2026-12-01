<?php

namespace App\Services\Auth;

class DisabledOAuthAdapter implements OAuthAdapterInterface
{
    public function isEnabled(string $provider): bool
    {
        return (bool) config("payments.oauth.{$provider}.enabled", false);
    }

    public function disabledReason(string $provider): string
    {
        return match ($provider) {
            'google' => '[MOCK / DISABLED] OAuth Google chưa được cấu hình GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET.',
            'microsoft_huit' => '[MOCK / DISABLED] OAuth Microsoft HUIT chưa được cấu hình quyền trường (MICROSOFT_HUIT_CLIENT_ID / SECRET).',
            default => '[MOCK / DISABLED] Nhà cung cấp OAuth không được hỗ trợ hoặc chưa cấu hình.',
        };
    }
}
