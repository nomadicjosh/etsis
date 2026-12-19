<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\RegistrationBatchService;

final readonly class ConfirmRegistrationCommandHandler implements CommandHandler
{
    public function __construct(
        private RegistrationBatchService $registrations,
    ) {
    }

    public function handle(ConfirmRegistrationCommand|Command $command): void
    {
        /** @var ConfirmRegistrationCommand $command */
        $this->registrations->commit(
            $command->operation,
            $command->selection,
            $command->revision,
            $command->reviewToken,
            $command->byStaff,
        );
    }
}
