<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class RecordServiceFeeDecisionCommandHandler implements CommandHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(RecordServiceFeeDecisionCommand|Command $command): void
    {
        /** @var RecordServiceFeeDecisionCommand $command */
        $this->service->confirm(
            $command->fee,
            $command->operation,
            $command->action,
            $command->details,
            $command->reason,
            $command->revision,
            $command->token,
        );
    }
}
