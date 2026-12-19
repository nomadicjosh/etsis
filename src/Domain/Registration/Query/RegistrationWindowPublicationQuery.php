<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The publication this staff member confirmed under a reviewed proof. */
final readonly class RegistrationWindowPublicationQuery implements Query
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
