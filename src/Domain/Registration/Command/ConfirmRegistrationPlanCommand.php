<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\RegistrationPlanSelection;
use Domain\Shared\ValueObject\EntityId;

/** Confirm a reviewed schedule plan for one student. */
final readonly class ConfirmRegistrationPlanCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public RegistrationPlanSelection $selection,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        public bool $byStaff,
    ) {
    }
}
