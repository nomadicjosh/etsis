<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service never overwrites an existing target draft and audits the clone. */
final readonly class CloneDegreeRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(CloneDegreeRequirementsCommand|Command $command): void
    {
        /** @var CloneDegreeRequirementsCommand $command */
        $this->requirements->cloneTo($command->source, $command->version, $command->program, $command->year, $command->specialization, $command->id);
    }
}
