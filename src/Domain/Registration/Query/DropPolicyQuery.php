<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The current drop policy of a term or section. */
final readonly class DropPolicyQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public ?EntityId $section = null,
    ) {
    }
}
