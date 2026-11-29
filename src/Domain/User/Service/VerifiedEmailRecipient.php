<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Shared\ValueObject\EntityId;

/** Internal recipient evidence. Callers authorize the person or run an admitted private delivery job. */
interface VerifiedEmailRecipient
{
    /** Current genuine account/email revision and proof, or null; never put this result in a browser or job. */
    public function verifiedRecipient(EntityId $owner, EntityId $person): ?array;
}
