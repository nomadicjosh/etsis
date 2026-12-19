<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Institutions attended by the signed-in owner, or by a person for authorized staff. */
final readonly class EducationBackgroundQuery implements Query
{
    public function __construct(
        public ?EntityId $person = null,
        public bool $staff = false,
    ) {
    }
}
