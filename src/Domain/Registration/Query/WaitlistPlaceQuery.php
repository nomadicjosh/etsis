<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's place on a section waitlist, for the student or staff. */
final readonly class WaitlistPlaceQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public bool $staff,
    ) {
    }
}
