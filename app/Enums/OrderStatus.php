<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case PendingConfirmation = 'pending_confirmation';
    case PendingPoApproval = 'pending_po_approval';
    case Confirmed = 'confirmed';
    case Picking = 'picking';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Refunded = 'refunded';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Confirmed, self::Expired, self::Cancelled],
            self::PendingConfirmation => [self::Confirmed, self::Cancelled],
            self::PendingPoApproval => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Picking, self::Cancelled],
            self::Picking => [self::Packed, self::Cancelled],
            // Packed -> Delivered is valid for HUIT counter pickup (shipping_method = huit_pickup) without external tracking.
            self::Packed => [self::Shipped, self::Delivered, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered => [self::Completed, self::Refunded],
            // Completed orders remain eligible for full refund within RMA/warranty window.
            self::Completed => [self::Refunded],
            self::Cancelled, self::Expired, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function allowsReservationRelease(): bool
    {
        return in_array($this, [
            self::PendingPayment,
            self::PendingConfirmation,
            self::PendingPoApproval,
            self::Confirmed,
            self::Picking,
            self::Packed,
        ], true);
    }

    public function allowsRma(): bool
    {
        return in_array($this, [self::Delivered, self::Completed], true);
    }
}
