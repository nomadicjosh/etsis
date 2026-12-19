<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A term’s registration window. */
final readonly class RegistrationWindowQuery implements Query
{
    public function __construct(
        public EntityId $term,
    ) {
    }
}
