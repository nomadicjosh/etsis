<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed specialization selection. */
final readonly class SelectStudentSpecializationsCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
