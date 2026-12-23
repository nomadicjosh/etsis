<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\PositionService;

final readonly class AssignEmployeePositionCommandHandler implements CommandHandler
{
    public function __construct(
        private PositionService $service,
    ) {
    }

    public function handle(AssignEmployeePositionCommand|Command $command): void
    {
        /** @var AssignEmployeePositionCommand $command */
        $this->service->assign(
            employee: $command->employee,
            id: $command->id,
            job: $command->job,
            jobVersion: $command->jobVersion,
            gradeVersion: $command->gradeVersion,
            from: $command->from,
            through: $command->through,
            rateMinor: $command->rateMinor,
            weeklyMinutes: $command->weeklyMinutes,
            reason: $command->reason,
            replaces: $command->replaces,
            replacedVersion: $command->replacedVersion
        );
    }
}
