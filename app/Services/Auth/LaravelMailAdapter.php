<?php

namespace App\Services\Auth;

use App\Mail\OrderConfirmationMail;
use App\Mail\PasswordResetMail;
use App\Mail\TwoFactorCodeMail;
use App\Mail\VerifyEmailMail;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class LaravelMailAdapter implements MailAdapterInterface
{
    public function isMockMode(): bool
    {
        $mailer = (string) config('mail.default', 'log');

        return in_array($mailer, ['log', 'array'], true);
    }

    public function sendVerificationEmail(User $user, string $verificationUrl): void
    {
        Mail::to($user->email)->send(new VerifyEmailMail($user, $verificationUrl, $this->isMockMode()));
    }

    public function sendPasswordResetEmail(User $user, string $resetUrl): void
    {
        Mail::to($user->email)->send(new PasswordResetMail($user, $resetUrl, $this->isMockMode()));
    }

    public function sendOrderConfirmationEmail(Order $order, string $recipientEmail): void
    {
        Mail::to($recipientEmail)->send(new OrderConfirmationMail($order, $this->isMockMode()));
    }

    public function sendTwoFactorCodeEmail(User $user, string $code, int $ttlMinutes = 10): void
    {
        Mail::to($user->email)->send(new TwoFactorCodeMail($user, $code, $ttlMinutes, $this->isMockMode()));
    }
}
