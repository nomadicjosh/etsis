<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records one reviewed graduation decision under the given operation. */
final readonly class ConfirmGraduationDecisionCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $operation,
        public string $action,
        public array $request,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
