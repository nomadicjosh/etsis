<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The publication this staff member recorded from the reviewed proof. */
final readonly class PublishedDropPolicyQuery implements Query
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $token,
        public ?EntityId $section = null,
    ) {
    }
}
