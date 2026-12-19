<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Catalog\ValueObject\CurriculumComponentKind;
use Domain\Shared\ValueObject\EntityId;

/** One page of a program's curriculum components. */
final readonly class ProgramSpecializationsQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public string $search = "",
        public ?EntityId $after = null,
        public ?CurriculumComponentKind $kind = null,
    ) {
    }
}
