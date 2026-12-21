<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\RequirementsService;

/** Publication is idempotent per reviewed operation and appends one event at the expected version. */
final readonly class PublishDegreeRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private RequirementsService $requirements)
    {
    }

    public function handle(PublishDegreeRequirementsCommand|Command $command): void
    {
        /** @var PublishDegreeRequirementsCommand $command */
        $this->requirements->publish($command->id, $command->token);
    }
}
