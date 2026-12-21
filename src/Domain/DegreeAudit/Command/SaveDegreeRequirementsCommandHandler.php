<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** The service rejects a stale revision, replays an identical save and audits the change. */
final readonly class SaveDegreeRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(SaveDegreeRequirementsCommand|Command $command): void
    {
        /** @var SaveDegreeRequirementsCommand $command */
        $this->requirements->save($command->id, $command->revision, $command->definition);
    }
}
