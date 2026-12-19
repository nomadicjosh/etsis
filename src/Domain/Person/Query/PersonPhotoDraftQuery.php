<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The actor's staged photo draft with its review token. */
final readonly class PersonPhotoDraftQuery implements Query
{
    public function __construct(
        public ?EntityId $person,
        public bool $staff,
        public EntityId $draft,
    ) {
    }
}
