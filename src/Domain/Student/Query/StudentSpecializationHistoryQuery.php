<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Curated specialization decision history. */
final readonly class StudentSpecializationHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public ?string $cursor = null,
    ) {
    }
}
