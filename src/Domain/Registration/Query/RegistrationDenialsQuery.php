<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Why earlier registration confirmations for one student and section were refused. */
final readonly class RegistrationDenialsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public bool $byStaff,
    ) {
    }
}
