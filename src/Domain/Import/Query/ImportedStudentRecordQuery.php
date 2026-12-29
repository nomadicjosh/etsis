<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The state of one imported student record, read back after a decision. */
final readonly class ImportedStudentRecordQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
