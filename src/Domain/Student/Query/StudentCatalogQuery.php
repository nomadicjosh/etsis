<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a student pursuit's catalog year. */
final readonly class StudentCatalogQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
    ) {
    }
}
