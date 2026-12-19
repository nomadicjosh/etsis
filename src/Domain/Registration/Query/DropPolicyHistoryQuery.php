<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Authorized summaries of a drop policy's publications. */
final readonly class DropPolicyHistoryQuery implements Query
{
    public function __construct(
        public EntityId $term,
        public ?string $cursor = null,
        public ?EntityId $section = null,
    ) {
    }
}
