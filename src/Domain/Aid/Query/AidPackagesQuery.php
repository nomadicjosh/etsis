<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Pages aid packages for an account. */
final readonly class AidPackagesQuery implements Query
{
    public function __construct(
        public EntityId $account,
        public string $mode,
        public ?EntityId $after,
    ) {
    }
}
