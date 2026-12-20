<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a primary-program selection; only seals a proof. */
final readonly class StudentPrimaryProgramReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
