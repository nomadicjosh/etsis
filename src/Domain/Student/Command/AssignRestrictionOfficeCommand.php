<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assigns a hold to an office under the caller’s operation id. */
final readonly class AssignRestrictionOfficeCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $office,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
