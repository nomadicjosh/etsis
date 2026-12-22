<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one aid package. */
final readonly class AidPackageQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $mode,
    ) {
    }
}
