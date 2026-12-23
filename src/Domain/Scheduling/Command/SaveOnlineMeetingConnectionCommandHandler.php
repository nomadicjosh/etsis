<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\OnlineMeetingConnections;

final readonly class SaveOnlineMeetingConnectionCommandHandler implements CommandHandler
{
    public function __construct(private OnlineMeetingConnections $service)
    {
    }

    public function handle(SaveOnlineMeetingConnectionCommand|Command $command): void
    {
        /** @var SaveOnlineMeetingConnectionCommand $command */
        $m = $command;
        $this->service->save($m->id, $m->version, $m->operation, $m->provider, $m->label, $m->enabled, $m->joinBefore, $m->credentials, $m->reason);
    }
}
