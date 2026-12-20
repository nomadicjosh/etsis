<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\SettlementService;

final readonly class ConfirmProcessorSettlementCommandHandler implements CommandHandler
{
    public function __construct(
        private SettlementService $settlements,
    ) {
    }

    public function handle(ConfirmProcessorSettlementCommand|Command $command): void
    {
        /** @var ConfirmProcessorSettlementCommand $command */
        $this->settlements->confirm($command->token);
    }
}
