<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementAdjustmentService;

/** The service checks the review, appends one event per operation and verifies the projection. */
final readonly class CommitRequirementAdjustmentCommandHandler implements CommandHandler
{
    public function __construct(private RequirementAdjustmentService $adjustments)
    {
    }

    public function handle(CommitRequirementAdjustmentCommand|Command $command): void
    {
        /** @var CommitRequirementAdjustmentCommand $command */
        $this->adjustments->commit($command->student, $command->assignment, $command->token, $command->specialization);
    }
}
