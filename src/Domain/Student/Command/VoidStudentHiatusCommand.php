<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Voids a hiatus at the reviewed revision. */
final readonly class VoidStudentHiatusCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $id,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
