<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads the identity ownership context for a person; the read is audited. */
final readonly class InstitutionalOwnershipCorrectionContextQuery implements Query
{
    public function __construct(
        public EntityId $source,
    ) {
    }
}
