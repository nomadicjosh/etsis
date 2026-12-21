<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Verifies one retained eligibility evaluation. */
final readonly class VerifyGraduationEvaluationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public int $version,
    ) {
    }
}
