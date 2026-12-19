<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Academic levels the graduate policy may name. */
final readonly class GraduatePolicyLevelsQuery implements Query
{
    public function __construct(
        public string $search = "",
        public ?EntityId $after = null,
    ) {
    }
}
