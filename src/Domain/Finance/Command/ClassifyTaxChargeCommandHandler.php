<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class ClassifyTaxChargeCommandHandler implements CommandHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(ClassifyTaxChargeCommand|Command $command): void
    {
        /** @var ClassifyTaxChargeCommand $command */
        $this->figures->classify(
            $command->account,
            $command->operation,
            $command->sequence,
            $command->qualified,
            $command->reason,
        );
    }
}
