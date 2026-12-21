<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The handoff a confirmation accepted, as it answers it; records nothing. */
final readonly class ConfirmedRestrictionHandoffQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
