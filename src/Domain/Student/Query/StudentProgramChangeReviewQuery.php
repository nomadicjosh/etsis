<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review replacing the current pursuit; only seals a proof. */
final readonly class StudentProgramChangeReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $program,
        public EntityId $entryTerm,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
