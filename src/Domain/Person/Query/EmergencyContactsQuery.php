<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Emergency contacts of the signed-in owner, or of a person for authorized staff. */
final readonly class EmergencyContactsQuery implements Query
{
    public function __construct(
        public ?EntityId $person = null,
        public bool $staff = false,
    ) {
    }
}
