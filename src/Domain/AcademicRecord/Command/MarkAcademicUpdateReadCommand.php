<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark one of the signed-in owner's academic notifications read, at the revision the owner reviewed. */
final readonly class MarkAcademicUpdateReadCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
