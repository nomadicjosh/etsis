<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\OnlineMeetingReconciliation;

final readonly class ConfirmOnlineMeetingResolutionCommandHandler implements CommandHandler
{
    public function __construct(private OnlineMeetingReconciliation $service)
    {
    }

    public function handle(ConfirmOnlineMeetingResolutionCommand|Command $command): void
    {
        /** @var ConfirmOnlineMeetingResolutionCommand $command */
        $m = $command;
        $this->service->commit($m->occurrence, $m->reviewToken);
    }
}
