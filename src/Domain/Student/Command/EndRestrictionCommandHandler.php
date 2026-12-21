<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class EndRestrictionCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(EndRestrictionCommand|Command $command): void
    {
        /** @var EndRestrictionCommand $command */
        $this->restrictions->end(
            $command->id,
            $command->endsOn,
            $command->revision,
            $command->operation,
            $command->reason,
        );
    }
}
