<?php

declare(strict_types=1);

namespace Application\Aid;

use Domain\Aid\Repository\PellParticipationRepository;
use Domain\Shared\Security\DutyAvailability;

/**
 * Pell is optional. An administrator turns it on in the staff workspace. While it is off, Pell and federal
 * exchange routes answer as missing and their duties are denied. Institutional aid, ISIR, eligibility, SAP
 * and costs of attendance stay available, and recorded Pell history stays verifiable.
 */
final readonly class PellFeature implements DutyAvailability
{
    /** Duties only Pell uses. Shared aid duties such as sis:aid:disburse stay with institutional aid. */
    public const array PERMISSION_PREFIXES = ['sis:aid:configure', 'sis:aid:exchange:'];

    public function __construct(private PellParticipationRepository $participation)
    {
    }

    public function enabled(): bool
    {
        return $this->participation->enabled();
    }

    public static function owns(string $permission): bool
    {
        return array_any(self::PERMISSION_PREFIXES, static fn(string $p): bool => str_starts_with($permission, $p));
    }

    public function available(string $permission): bool
    {
        return !self::owns($permission) || $this->enabled();
    }
}
