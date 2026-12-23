<?php

declare(strict_types=1);

namespace Domain\Office\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Office\Service\OfficeService;

final readonly class DelegateOfficeCommandHandler implements CommandHandler
{
    public function __construct(private OfficeService $service)
    {
    }

    public function handle(DelegateOfficeCommand|Command $command): void
    {
        /** @var DelegateOfficeCommand $command */
        $m = $command;
        $this->service->delegate($m->office, $m->user, $m->startsOn, $m->active, $m->revision, $m->endsOn);
    }
}
