<?php

declare(strict_types=1);

namespace Domain\Scheduling;

use function Codefy\Framework\Helpers\trans;

enum BookingUpdateKind: string
{
    case Approved = 'approved';
    case Cancelled = 'cancelled';
    case MeetingCancelled = 'meeting_cancelled';
    case Rescheduled = 'rescheduled';

    public function label(): string
    {
        return match ($this) {
            self::Approved => trans('Request approved'),
            self::Cancelled => trans('Booking cancelled'),
            self::MeetingCancelled => trans('Meeting cancelled'),
            self::Rescheduled => trans('Meeting rescheduled'),
        };
    }
}
