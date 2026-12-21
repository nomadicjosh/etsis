<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service checks the draft revision and audits the move. */
final readonly class ReuseDegreeRequirementGroupsCommandHandler implements CommandHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(ReuseDegreeRequirementGroupsCommand|Command $command): void
    {
        /** @var ReuseDegreeRequirementGroupsCommand $command */
        $this->requirements->reuseLegacy($command->id, $command->revision);
    }
}
