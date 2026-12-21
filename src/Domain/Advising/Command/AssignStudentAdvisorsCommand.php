<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed change to a student pursuit's advisors. */
final readonly class AssignStudentAdvisorsCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $operation,
        public array $rows,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
