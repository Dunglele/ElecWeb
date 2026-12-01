<?php

namespace App\Services\Auth;

interface OAuthAdapterInterface
{
    public function isEnabled(string $provider): bool;

    public function disabledReason(string $provider): string;
}
