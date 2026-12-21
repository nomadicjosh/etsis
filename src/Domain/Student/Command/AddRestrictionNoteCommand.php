<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Adds a note to a hold under the caller’s note id. */
final readonly class AddRestrictionNoteCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
