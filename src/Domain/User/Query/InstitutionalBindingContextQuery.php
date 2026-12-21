<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a person's provider identity bindings; the read is audited. */
final readonly class InstitutionalBindingContextQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
