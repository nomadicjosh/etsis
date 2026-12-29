<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of imported student records in a state, optionally for one import job. */
final readonly class ImportedStudentsQuery implements Query
{
    public function __construct(
        public string $state = 'unverified',
        public ?EntityId $job = null,
        public ?EntityId $after = null,
    ) {
    }
}
