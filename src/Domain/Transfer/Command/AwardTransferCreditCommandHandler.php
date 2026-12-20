<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferService;

final readonly class AwardTransferCreditCommandHandler implements CommandHandler
{
    public function __construct(private TransferService $service)
    {
    }

    public function handle(AwardTransferCreditCommand|Command $command): void
    {
        /** @var AwardTransferCreditCommand $command */
        $this->service->award($command->request);
    }
}
