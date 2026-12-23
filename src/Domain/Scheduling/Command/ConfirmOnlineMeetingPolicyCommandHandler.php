<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\OnlineMeetingPolicies;

final readonly class ConfirmOnlineMeetingPolicyCommandHandler implements CommandHandler
{
    public function __construct(private OnlineMeetingPolicies $service)
    {
    }

    public function handle(ConfirmOnlineMeetingPolicyCommand|Command $command): void
    {
        /** @var ConfirmOnlineMeetingPolicyCommand $command */
        $m = $command;
        $this->service->commit($m->section, $m->reviewToken);
    }
}
