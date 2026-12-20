<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a student activity decision; only seals a proof. */
final readonly class StudentActivityReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public bool $active,
        public string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
    ) {
    }
}
