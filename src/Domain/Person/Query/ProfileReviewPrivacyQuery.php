<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Directory privacy notice for one person listed in the profile requests worklist. */
final readonly class ProfileReviewPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
