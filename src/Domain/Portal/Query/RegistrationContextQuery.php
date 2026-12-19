<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** What the signed-in student needs to start registration. */
final readonly class RegistrationContextQuery implements Query
{
    public function __construct(
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
