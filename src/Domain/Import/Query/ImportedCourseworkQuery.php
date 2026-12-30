<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current and original facts of a verified imported course grade, for correction. */
final readonly class ImportedCourseworkQuery implements Query
{
    public function __construct(
        public EntityId $record,
    ) {
    }
}
