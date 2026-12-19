<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\GraduateCourseApprovalService;

final readonly class DecideGraduateCourseApprovalCommandHandler implements CommandHandler
{
    public function __construct(private GraduateCourseApprovalService $approvals)
    {
    }

    public function handle(DecideGraduateCourseApprovalCommand|Command $command): void
    {
        /** @var DecideGraduateCourseApprovalCommand $command */
        $this->approvals->confirm(
            $command->student,
            $command->section,
            $command->pursuit,
            $command->operation,
            $command->action,
            $command->version,
            $command->reason,
            $command->revision,
            $command->effectiveAt,
            $command->reviewToken,
        );
    }
}
