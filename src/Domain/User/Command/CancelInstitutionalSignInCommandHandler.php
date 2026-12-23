<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\InstitutionalLoginAttempts;

final readonly class CancelInstitutionalSignInCommandHandler implements CommandHandler
{
    public function __construct(
        private InstitutionalLoginAttempts $attempts,
    ) {
    }

    public function handle(CancelInstitutionalSignInCommand|Command $command): void
    {
        /** @var CancelInstitutionalSignInCommand $command */
        $this->attempts->cancel($command->browser);
    }
}
