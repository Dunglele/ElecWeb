<?php

namespace App\Services\Auth;

use App\Models\Order;
use App\Models\User;

interface MailAdapterInterface
{
    public function isMockMode(): bool;

    public function sendVerificationEmail(User $user, string $verificationUrl): void;

    public function sendPasswordResetEmail(User $user, string $resetUrl): void;

    public function sendOrderConfirmationEmail(Order $order, string $recipientEmail): void;
}
