<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\RoomService;

final readonly class CreateRoomCommandHandler implements CommandHandler
{
    public function __construct(private RoomService $service)
    {
    }

    public function handle(CreateRoomCommand|Command $command): void
    {
        /** @var CreateRoomCommand $command */
        $m = $command;
        $this->service->create($m->code, $m->name, $m->building, $m->capacity, $m->id);
    }
}
