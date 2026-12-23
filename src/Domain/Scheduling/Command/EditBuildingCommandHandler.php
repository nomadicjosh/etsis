<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BuildingService;

final readonly class EditBuildingCommandHandler implements CommandHandler
{
    public function __construct(private BuildingService $service)
    {
    }

    public function handle(EditBuildingCommand|Command $command): void
    {
        /** @var EditBuildingCommand $command */
        $m = $command;
        $this->service->edit($m->id, $m->code, $m->name, $m->revision);
    }
}
