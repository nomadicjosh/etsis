<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Places or releases a reviewed document hold. */
final readonly class ConfirmAdmissionDocumentHoldCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $operation,
        public string $scope,
        public string $action,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
