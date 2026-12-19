<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TaxFormRequestService;

final readonly class ChangeTaxFormRequestCommandHandler implements CommandHandler
{
    public function __construct(private TaxFormRequestService $requests)
    {
    }

    public function handle(ChangeTaxFormRequestCommand|Command $command): void
    {
        /** @var ChangeTaxFormRequestCommand $command */
        $this->requests->change(
            $command->student,
            $command->id,
            $command->year,
            $command->kind,
            $command->action,
            $command->staff,
        );
    }
}
