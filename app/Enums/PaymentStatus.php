<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Initiated = 'initiated';
    case PendingVerification = 'pending_verification';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case LateException = 'late_exception';
    case RefundPending = 'refund_pending';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /**
     * Allowed state transitions per ADR-0002.
     * Note: Transitions from Failed / Expired / Cancelled -> LateException are strictly
     * reserved for the verified payment callback service when real funds arrive late
     * after an attempt expired/failed/cancelled; never triggered by arbitrary user action.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Initiated => [self::PendingVerification, self::Succeeded, self::Failed, self::Expired, self::Cancelled, self::LateException],
            self::PendingVerification => [self::Succeeded, self::Failed, self::Expired, self::Cancelled, self::LateException],
            self::Failed, self::Expired, self::Cancelled => [self::LateException],
            self::Succeeded => [self::RefundPending],
            self::LateException => [self::RefundPending],
            self::RefundPending => [self::PartiallyRefunded, self::Refunded],
            self::PartiallyRefunded => [self::RefundPending],
            self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function requiresVerifiedCallbackFor(self $next): bool
    {
        return $next === self::LateException
            && in_array($this, [self::Failed, self::Expired, self::Cancelled], true);
    }
}
