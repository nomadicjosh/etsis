<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Enrollment load choices for a SAP assessment. */
final readonly class SapLoadChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public ?EntityId $after = null,
    ) {
    }
}
