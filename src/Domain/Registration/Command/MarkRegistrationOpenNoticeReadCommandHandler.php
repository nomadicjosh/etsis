<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationOpenService;

final readonly class MarkRegistrationOpenNoticeReadCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationOpenService $notices,
    ) {
    }

    public function handle(MarkRegistrationOpenNoticeReadCommand|Command $command): void
    {
        /** @var MarkRegistrationOpenNoticeReadCommand $command */
        $this->notices->read($command->term, $command->revision);
    }
}
