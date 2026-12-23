<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class ConfirmOpeningConversionCommandHandler implements CommandHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(ConfirmOpeningConversionCommand|Command $command): void
    {
        /** @var ConfirmOpeningConversionCommand $command */
        $this->service->confirm($command->token);
    }
}
