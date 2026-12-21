<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a pursuit decision this reviewer committed; records nothing. */
final readonly class WorkPursuitDecisionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $credit,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
