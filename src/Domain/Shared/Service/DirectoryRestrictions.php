<?php

declare(strict_types=1);

namespace Domain\Shared\Service;

use Domain\Shared\ValueObject\EntityId;

/**
 * Whether a person's directory details should be withheld outside the office today. It is read by background work
 * that has no signed-in staff member, so it returns only a yes or no and never the reason, office or history.
 */
interface DirectoryRestrictions
{
    /**
     * True for a current directory restriction or one that needs history review. Throws when the sources cannot be
     * read within their budget; callers must then treat the person as restricted.
     */
    public function restricted(EntityId $person): bool;
}
