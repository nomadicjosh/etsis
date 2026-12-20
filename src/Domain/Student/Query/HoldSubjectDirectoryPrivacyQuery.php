<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read the directory privacy choice that applies to a hold subject. */
final readonly class HoldSubjectDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
