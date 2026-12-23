<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\OnlineMeetingHosts;

final readonly class ConfirmOnlineMeetingHostCommandHandler implements CommandHandler
{
    public function __construct(private OnlineMeetingHosts $service)
    {
    }

    public function handle(ConfirmOnlineMeetingHostCommand|Command $command): void
    {
        /** @var ConfirmOnlineMeetingHostCommand $command */
        $m = $command;
        $this->service->commit($m->person, $m->reviewToken);
    }
}
