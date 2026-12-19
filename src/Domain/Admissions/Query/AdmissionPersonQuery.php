<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person, for its owner or a person manager. */
final readonly class AdmissionPersonQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
