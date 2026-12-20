<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back a confirmed program assignment without recording anything. */
final readonly class AssignedStudentProgramQuery implements Query
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
