<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Compare a retained mark with the current attempt (an audited read). */
final readonly class ArchivedMarkComparisonQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $kind,
        public EntityId $mark,
        public int $version,
        public ?EntityId $current = null,
        public ?EntityId $otherRemoved = null,
        public ?int $withdrawalSequence = null,
    ) {
    }
}
