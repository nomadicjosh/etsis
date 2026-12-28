<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Shared\Security\StudentAccess;
use Domain\User\Service\SignInBrowsers;

final readonly class RecognizeSignInBrowserCommandHandler implements CommandHandler
{
    public function __construct(private SignInBrowsers $browsers, private StudentAccess $access)
    {
    }

    public function handle(RecognizeSignInBrowserCommand|Command $command): void
    {
        /** @var RecognizeSignInBrowserCommand $command */
        $this->browsers->recognize($this->access->authenticatedUserId(), $command->token, $command->userAgent);
    }
}
