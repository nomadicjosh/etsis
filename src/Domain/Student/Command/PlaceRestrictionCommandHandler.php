<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Restriction;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PlaceRestrictionCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(PlaceRestrictionCommand|Command $command): void
    {
        /** @var PlaceRestrictionCommand $command */
        $this->restrictions->create(
            new Restriction(
                $command->id,
                $command->person,
                $command->code,
                $command->severity,
                $command->dates,
                $command->blocksStaff,
            ),
            $command->note,
            $command->office,
        );
    }
}
