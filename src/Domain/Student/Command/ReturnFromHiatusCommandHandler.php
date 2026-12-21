<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\HiatusReturnService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReturnFromHiatusCommandHandler implements CommandHandler
{
    public function __construct(private HiatusReturnService $returns)
    {
    }

    public function handle(ReturnFromHiatusCommand|Command $command): void
    {
        /** @var ReturnFromHiatusCommand $command */
        $this->returns->commit($command->student, $command->hiatus, $command->plan, $command->note);
    }
}
