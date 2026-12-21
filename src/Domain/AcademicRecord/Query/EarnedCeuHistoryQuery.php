<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One enrollment's earned CEU decisions, one page at a time. */
final readonly class EarnedCeuHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public ?string $cursor = null,
        public bool $removed = false,
        public ?EntityId $decision = null,
    ) {
    }
}
