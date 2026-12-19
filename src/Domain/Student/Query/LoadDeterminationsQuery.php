<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Recorded load determinations for a pursuit and term. */
final readonly class LoadDeterminationsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public string $channel,
        public ?EntityId $after = null,
    ) {
    }
}
