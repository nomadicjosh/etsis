<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One SAP outcome. */
final readonly class SapOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $mode = 'staff',
    ) {
    }
}
