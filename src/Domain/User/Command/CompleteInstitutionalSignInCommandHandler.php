<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\{InstitutionalLoginService, InstitutionalSignInHandoff, LoginSessionAuthority};
use Domain\User\ValueObject\InstitutionalSessionReceipt;

final readonly class CompleteInstitutionalSignInCommandHandler implements CommandHandler
{
    public function __construct(
        private InstitutionalLoginService $login,
        private LoginSessionAuthority $sessions,
        private InstitutionalSignInHandoff $handoff,
    ) {
    }

    public function handle(CompleteInstitutionalSignInCommand|Command $command): void
    {
        /** @var CompleteInstitutionalSignInCommand $command */
        if ($command->previous !== null) {
            $this->sessions->current($command->previous);
        }
        $cookie = $this->login->exchange(
            $command->provider,
            $command->state,
            $command->code,
            $command->browser,
            $command->previous
        );
        $this->handoff->deposit(
            $command->handoff->hash(),
            InstitutionalSessionReceipt::seal($command->handoff, $cookie)->sealed
        );
    }
}
