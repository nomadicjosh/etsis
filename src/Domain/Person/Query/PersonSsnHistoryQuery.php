<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a person's SSN correction history for authorized auditors. */
final readonly class PersonSsnHistoryQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?string $cursor = null,
    ) {
    }
}
