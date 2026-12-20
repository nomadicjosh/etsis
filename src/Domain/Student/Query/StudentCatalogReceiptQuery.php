<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a recorded catalog-year decision by its operation. */
final readonly class StudentCatalogReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $operation,
    ) {
    }
}
