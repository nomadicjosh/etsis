<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark one of the signed-in owner's course-registration notifications read, at the revision the owner reviewed. */
final readonly class MarkEnrollmentUpdateReadCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public int $revision,
    ) {
    }
}
