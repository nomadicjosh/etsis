<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Verifies a pursuit's academic records and their history. */
final readonly class AcademicInputVerificationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
    ) {
    }
}
