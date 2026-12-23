<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\RoomService;

final readonly class EditRoomCommandHandler implements CommandHandler
{
    public function __construct(private RoomService $service)
    {
    }

    public function handle(EditRoomCommand|Command $command): void
    {
        /** @var EditRoomCommand $command */
        $m = $command;
        $this->service->edit($m->id, $m->code, $m->name, $m->building, $m->capacity, $m->revision);
    }
}
