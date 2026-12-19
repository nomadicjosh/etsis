<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark one of the signed-in owner's academic standing notifications read, at the revision the owner reviewed. */
final readonly class MarkStandingUpdateReadCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
