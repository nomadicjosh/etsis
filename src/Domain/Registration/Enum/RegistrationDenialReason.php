<?php

declare(strict_types=1);

namespace Domain\Registration\Enum;

use function Codefy\Framework\Helpers\trans;

/** Fixed denial codes. Denial history never stores free text or another student's details. */
enum RegistrationDenialReason: string
{
    case EarlierWaitlistPriority = 'earlier_waitlist_priority';
    case TimetableConflict = 'timetable_conflict';
    case PrerequisitesMissing = 'prerequisites_missing';
    case PricingUnresolved = 'pricing_unresolved';
    case RegistrationRefused = 'registration_refused';

    public function label(): string
    {
        return match ($this) {
            self::EarlierWaitlistPriority => trans('An earlier waitlist request had priority for the open seat.'),
            self::TimetableConflict => trans('The section overlapped another published meeting.'),
            self::PrerequisitesMissing => trans('The course prerequisites were not met.'),
            self::PricingUnresolved => trans('The registration charges could not be confirmed.'),
            self::RegistrationRefused => trans(
                'Final checks refused the registration. Check activity, holds, course limits, seats and billing.',
            ),
        };
    }
}
