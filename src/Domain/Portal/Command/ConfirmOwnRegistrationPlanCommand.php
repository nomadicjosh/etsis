<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\RegistrationPlanSelection;
use Domain\Shared\ValueObject\EntityId;

/** Confirm the signed-in student's reviewed schedule plan. */
final readonly class ConfirmOwnRegistrationPlanCommand implements Command
{
    public function __construct(
        public RegistrationPlanSelection $selection,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
