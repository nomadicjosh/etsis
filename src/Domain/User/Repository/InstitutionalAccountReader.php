<?php

declare(strict_types=1);

namespace Domain\User\Repository;

use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalAccount;

/** Internal source snapshot by an already selected account; email lookup never establishes authority. */
interface InstitutionalAccountReader
{
    public function current(EntityId $user): ?InstitutionalAccount;
}
