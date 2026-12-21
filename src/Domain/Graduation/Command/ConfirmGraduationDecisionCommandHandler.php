<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Graduation\Service\GraduationService;

/** The service validates the review proof, appends once per operation and verifies the result. */
final readonly class ConfirmGraduationDecisionCommandHandler implements CommandHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(ConfirmGraduationDecisionCommand|Command $command): void
    {
        /** @var ConfirmGraduationDecisionCommand $command */
        $this->graduation->confirm(
            $command->student,
            $command->pursuit,
            $command->operation,
            $command->action,
            $command->request,
            $command->revision,
            $command->reason,
            $command->token,
        );
    }
}
