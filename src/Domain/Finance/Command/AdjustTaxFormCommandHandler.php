<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class AdjustTaxFormCommandHandler implements CommandHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(AdjustTaxFormCommand|Command $command): void
    {
        /** @var AdjustTaxFormCommand $command */
        $this->figures->adjust(
            $command->student,
            $command->year,
            $command->sequence,
            $command->exclusion,
            $command->halfTime,
            $command->graduate,
            $command->reason,
        );
    }
}
