<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One retained eligibility evaluation. */
final readonly class GraduationEvaluationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public int $version,
        public string $channel,
    ) {
    }
}
