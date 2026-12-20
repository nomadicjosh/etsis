<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class ConfirmTransferAwardChangeCommandHandler implements CommandHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    public function handle(ConfirmTransferAwardChangeCommand|Command $command): void
    {
        /** @var ConfirmTransferAwardChangeCommand $command */
        $this->service->confirm(
            $command->student,
            $command->award,
            $command->operation,
            $command->change,
            $command->revision,
            $command->reviewToken,
        );
    }
}
