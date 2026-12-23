<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\{InstitutionalLoginAttempts, LoginSessionAuthority};

final readonly class BeginInstitutionalSignInCommandHandler implements CommandHandler
{
    public function __construct(
        private InstitutionalLoginAttempts $attempts,
        private LoginSessionAuthority $sessions,
    ) {
    }

    public function handle(BeginInstitutionalSignInCommand|Command $command): void
    {
        /** @var BeginInstitutionalSignInCommand $command */
        if ($command->previous !== null) {
            $this->sessions->current($command->previous);
        }
        $this->attempts->begin($command->provider, $command->priorBrowser, $command->browser->value);
    }
}
