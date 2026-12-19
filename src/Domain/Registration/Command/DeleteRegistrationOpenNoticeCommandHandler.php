<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationOpenService;

final readonly class DeleteRegistrationOpenNoticeCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationOpenService $notices,
    ) {
    }

    public function handle(DeleteRegistrationOpenNoticeCommand|Command $command): void
    {
        /** @var DeleteRegistrationOpenNoticeCommand $command */
        $this->notices->delete($command->term, $command->revision);
    }
}
