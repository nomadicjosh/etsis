<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's address book: the signed-in owner's, or a person's for authorized staff. */
final readonly class PersonAddressesQuery implements Query
{
    public function __construct(
        public ?EntityId $person = null,
        public bool $staff = false,
    ) {
    }
}
