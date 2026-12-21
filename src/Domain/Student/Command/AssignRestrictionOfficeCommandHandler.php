<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class AssignRestrictionOfficeCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(AssignRestrictionOfficeCommand|Command $command): void
    {
        /** @var AssignRestrictionOfficeCommand $command */
        $this->restrictions->bind(
            $command->id,
            $command->office,
            $command->operation,
            $command->revision,
            $command->reason,
        );
    }
}
