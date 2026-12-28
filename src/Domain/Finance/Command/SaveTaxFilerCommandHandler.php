<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class SaveTaxFilerCommandHandler implements CommandHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(SaveTaxFilerCommand|Command $command): void
    {
        /** @var SaveTaxFilerCommand $command */
        $this->figures->saveFiler($command->version, $command->input);
    }
}
