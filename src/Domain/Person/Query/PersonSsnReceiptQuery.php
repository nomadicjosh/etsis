<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an SSN correction this staff member recorded. */
final readonly class PersonSsnReceiptQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] public ?SocialSecurityNumber $number,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
