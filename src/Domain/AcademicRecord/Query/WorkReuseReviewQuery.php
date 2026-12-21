<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals one proof for reusing selected earlier records; records nothing. */
final readonly class WorkReuseReviewQuery implements Query
{
    /** @param array<mixed> $credits */
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public array $credits,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
