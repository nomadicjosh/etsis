<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class ConfirmInternalTransferCommandHandler implements CommandHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(ConfirmInternalTransferCommand|Command $command): void
    {
        /** @var ConfirmInternalTransferCommand $command */
        $this->service->confirm(
            $command->student,
            $command->assignment,
            $command->operation,
            $command->action,
            $command->request,
            $command->reason,
            $command->revision,
            $command->token,
        );
    }
}
