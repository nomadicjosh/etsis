<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of programs published to the public catalog. */
final readonly class ProgramListingsQuery implements Query
{
    public function __construct(
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
