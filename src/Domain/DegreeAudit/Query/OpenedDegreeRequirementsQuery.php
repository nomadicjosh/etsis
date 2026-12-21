<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The working draft opened for a program year, without creating one. */
final readonly class OpenedDegreeRequirementsQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public EntityId $year,
        public ?EntityId $specialization = null,
    ) {
    }
}
