<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SaveRestrictionFollowUpCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(SaveRestrictionFollowUpCommand|Command $command): void
    {
        /** @var SaveRestrictionFollowUpCommand $command */
        $this->restrictions->saveFollowUp(
            $command->id,
            $command->office,
            $command->workRevision,
            $command->assignee,
            $command->followUpOn,
        );
    }
}
