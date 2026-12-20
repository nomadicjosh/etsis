<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read back a confirmed primary-program selection without recording anything. */
final readonly class SelectedStudentPrimaryProgramQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
