<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The verified identity labels a profile request concerns. */
final readonly class ProfileIdentityQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
    ) {
    }
}
