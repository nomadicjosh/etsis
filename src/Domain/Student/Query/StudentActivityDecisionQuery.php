<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back the receipt of a confirmed activity decision; records nothing. */
final readonly class StudentActivityDecisionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
