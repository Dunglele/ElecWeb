<?php

namespace App\Enums;

enum RfqStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Quoted = 'quoted';
    case Accepted = 'accepted';
    case ConvertedToOrder = 'converted_to_order';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::UnderReview, self::Cancelled],
            self::UnderReview => [self::Quoted, self::Rejected, self::Cancelled],
            self::Quoted => [self::Accepted, self::Expired, self::Rejected, self::Cancelled],
            self::Accepted => [self::ConvertedToOrder, self::Expired],
            self::ConvertedToOrder, self::Rejected, self::Expired, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
