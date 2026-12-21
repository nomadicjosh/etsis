<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a grade-comparison publication. */
final readonly class GradeComparisonPolicyReceiptQuery implements Query
{
    public function __construct(
        public EntityId $publication,
    ) {
    }
}
