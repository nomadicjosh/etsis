<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\HiatusService;

/** The service authorizes, locks, verifies and audits. */
final readonly class VoidStudentHiatusCommandHandler implements CommandHandler
{
    public function __construct(private HiatusService $hiatuses)
    {
    }

    public function handle(VoidStudentHiatusCommand|Command $command): void
    {
        /** @var VoidStudentHiatusCommand $command */
        $this->hiatuses->void($command->student, $command->id, $command->operation, $command->revision, $command->note);
    }
}
