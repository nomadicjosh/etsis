<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferService;

final readonly class AddTransferInstitutionCommandHandler implements CommandHandler
{
    public function __construct(private TransferService $service)
    {
    }

    public function handle(AddTransferInstitutionCommand|Command $command): void
    {
        /** @var AddTransferInstitutionCommand $command */
        $this->service->addInstitution($command->code, $command->name, $command->id);
    }
}
