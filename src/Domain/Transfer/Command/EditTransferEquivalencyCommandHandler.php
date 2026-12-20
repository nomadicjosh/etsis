<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Transfer\Service\TransferCatalogService;

final readonly class EditTransferEquivalencyCommandHandler implements CommandHandler
{
    public function __construct(private TransferCatalogService $service)
    {
    }

    public function handle(EditTransferEquivalencyCommand|Command $command): void
    {
        /** @var EditTransferEquivalencyCommand $command */
        $this->service->editEquivalency(
            $command->id,
            $command->dates,
            $command->minimumGradeRank,
            $command->creditsMilli,
            $command->awardedGrade,
            $command->revision,
        );
    }
}
