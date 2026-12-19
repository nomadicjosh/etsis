<?php

declare(strict_types=1);

namespace Domain\Shared\Security;

/** Says whether an institution-level switch currently removes a duty from everyone. */
interface DutyAvailability
{
    public function available(string $permission): bool;
}
