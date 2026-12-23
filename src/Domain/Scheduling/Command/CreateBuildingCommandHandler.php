<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BuildingService;

final readonly class CreateBuildingCommandHandler implements CommandHandler
{
    public function __construct(private BuildingService $service)
    {
    }

    public function handle(CreateBuildingCommand|Command $command): void
    {
        /** @var CreateBuildingCommand $command */
        $m = $command;
        $this->service->create($m->code, $m->name, $m->id);
    }
}
