<?php

declare(strict_types=1);

namespace Domain\Office\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Office\Service\OfficeService;

final readonly class SaveOfficeCommandHandler implements CommandHandler
{
    public function __construct(private OfficeService $service)
    {
    }

    public function handle(SaveOfficeCommand|Command $command): void
    {
        /** @var SaveOfficeCommand $command */
        $m = $command;
        $this->service->save($m->id, $m->code, $m->name, $m->active, $m->revision);
    }
}
