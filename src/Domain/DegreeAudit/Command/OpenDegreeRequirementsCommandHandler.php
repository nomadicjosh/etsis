<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service locks the program year, authorizes catalog managers and audits a created draft. */
final readonly class OpenDegreeRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(OpenDegreeRequirementsCommand|Command $command): void
    {
        /** @var OpenDegreeRequirementsCommand $command */
        $this->requirements->open($command->program, $command->year, $command->specialization, $command->id);
    }
}
