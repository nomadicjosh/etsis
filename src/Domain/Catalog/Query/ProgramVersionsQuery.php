<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a program's publication history. */
final readonly class ProgramVersionsQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public ?string $cursor = null,
    ) {
    }
}
