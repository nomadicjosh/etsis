<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\HiatusWorkflowService;
use Domain\Student\StudentHiatus;

/** The service authorizes, locks, verifies and audits. */
final readonly class StartStudentHiatusCommandHandler implements CommandHandler
{
    public function __construct(private HiatusWorkflowService $workflow)
    {
    }

    public function handle(StartStudentHiatusCommand|Command $command): void
    {
        /** @var StartStudentHiatusCommand $command */
        $this->workflow->commit(
            new StudentHiatus($command->id, $command->student, $command->code, $command->dates),
            $command->note,
            $command->impact,
            $command->reviewToken,
        );
    }
}
