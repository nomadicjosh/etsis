<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferCatalogService;

final readonly class EditTransferLabelCommandHandler implements CommandHandler
{
    public function __construct(private TransferCatalogService $service)
    {
    }

    public function handle(EditTransferLabelCommand|Command $command): void
    {
        /** @var EditTransferLabelCommand $command */
        $this->service->editLabel($command->kind, $command->id, $command->code, $command->title, $command->revision);
    }
}
