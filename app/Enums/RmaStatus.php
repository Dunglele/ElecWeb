<?php

namespace App\Enums;

enum RmaStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case ApprovedAwaitingReturn = 'approved_awaiting_return';
    case ItemReceived = 'item_received';
    case Inspected = 'inspected';
    case ResolvedReplaced = 'resolved_replaced';
    case ResolvedRefunded = 'resolved_refunded';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::UnderReview, self::Rejected, self::Cancelled],
            self::UnderReview => [self::ApprovedAwaitingReturn, self::Rejected],
            self::ApprovedAwaitingReturn => [self::ItemReceived],
            self::ItemReceived => [self::Inspected],
            self::Inspected => [self::ResolvedReplaced, self::ResolvedRefunded, self::Rejected],
            self::ResolvedReplaced, self::ResolvedRefunded, self::Rejected, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
