<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a proof for a pursuit decision; records nothing. */
final readonly class WorkPursuitReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $credit,
        public EntityId $assignment,
        public string $action,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
