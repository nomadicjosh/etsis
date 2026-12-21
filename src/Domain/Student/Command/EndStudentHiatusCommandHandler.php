<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\HiatusService;

/** The service authorizes, locks, verifies and audits. */
final readonly class EndStudentHiatusCommandHandler implements CommandHandler
{
    public function __construct(private HiatusService $hiatuses)
    {
    }

    public function handle(EndStudentHiatusCommand|Command $command): void
    {
        /** @var EndStudentHiatusCommand $command */
        $this->hiatuses->end(
            $command->student,
            $command->id,
            $command->operation,
            $command->endsOn,
            $command->revision,
            $command->note,
        );
    }
}
