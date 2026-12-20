<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed specialization requirements assignment. */
final readonly class AssignStudentSpecializationRequirementsCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $specialization,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
