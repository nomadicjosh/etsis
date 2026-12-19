<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\ValueObject\EntityId;

/** Review an SSN correction before it is recorded; issues the review proof. */
final readonly class PersonSsnReviewQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public int $version,
        #[\SensitiveParameter] public ?SocialSecurityNumber $number,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
