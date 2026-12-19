<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student record created by matriculation, for its owner or a student reader. */
final readonly class AdmittedStudentQuery implements Query
{
    public function __construct(
        public EntityId $student,
    ) {
    }
}
