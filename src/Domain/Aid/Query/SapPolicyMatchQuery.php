<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The SAP policy that applies to a student’s pursuit and term. */
final readonly class SapPolicyMatchQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public ?EntityId $load = null,
    ) {
    }
}
