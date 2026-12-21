<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ConfirmRestrictionHandoffCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(ConfirmRestrictionHandoffCommand|Command $command): void
    {
        /** @var ConfirmRestrictionHandoffCommand $command */
        $this->restrictions->confirmHandoff($command->id, $command->reviewToken, $command->acknowledgeAccess);
    }
}
