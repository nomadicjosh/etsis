<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a person's protected profile history for authorized staff. */
final readonly class PersonHistoryPageQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public int $after,
        public ?int $throughVersion = null,
    ) {
    }
}
