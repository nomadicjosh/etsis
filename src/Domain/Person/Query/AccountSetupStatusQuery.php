<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether a person's account setup link is pending, without the link. */
final readonly class AccountSetupStatusQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
