<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records the reviewed withdrawal action. */
final readonly class ConfirmAdmissionWithdrawalCommand implements Command
{
    public function __construct(
        public EntityId $application,
        #[\SensitiveParameter] public string $reviewToken,
        public bool $mine,
    ) {
    }
}
