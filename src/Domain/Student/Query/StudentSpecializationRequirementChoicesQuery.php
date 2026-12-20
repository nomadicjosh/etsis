<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Requirement versions that may be assigned to one selected specialization. */
final readonly class StudentSpecializationRequirementChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $specialization,
        public ?string $cursor = null,
    ) {
    }
}
