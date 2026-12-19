<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of programs shown to applicants, by optional search text. */
final readonly class CampusProgramsQuery implements Query
{
    public function __construct(
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
