<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's Moodle link status. */
final readonly class MoodlePersonLinkQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
