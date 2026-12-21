<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The store receipt of a grade-change decision confirmed under this review. */
final readonly class ResolvedGradeChangeQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
