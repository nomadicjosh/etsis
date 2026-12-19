<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Mark one of the signed-in owner's admission updates read up to the revision the owner reviewed. */
final readonly class MarkAdmissionUpdateReadCommand implements Command
{
    public function __construct(
        public EntityId $notice,
        public EntityId $application,
        public int $revision,
    ) {
    }
}
