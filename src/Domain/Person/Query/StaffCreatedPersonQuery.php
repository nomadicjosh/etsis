<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The person a staff member created under the operation. */
final readonly class StaffCreatedPersonQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public string $givenName,
        public string $familyName,
        #[\SensitiveParameter] public string $email,
        public ?string $institutionalId = null,
    ) {
    }
}
