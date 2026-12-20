<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review closing or reopening a pursuit; only seals a proof. */
final readonly class StudentProgramStatusReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public bool $active,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
