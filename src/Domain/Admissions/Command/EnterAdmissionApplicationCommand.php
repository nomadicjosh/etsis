<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Admissions staff enter an application directly under a caller identifier. */
final readonly class EnterAdmissionApplicationCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $person,
        public EntityId $program,
        public EntityId $entryTerm,
    ) {
    }
}
