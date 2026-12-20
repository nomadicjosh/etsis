<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentProgramStatusService;

final readonly class ChangeStudentProgramStatusCommandHandler implements CommandHandler
{
    public function __construct(private StudentProgramStatusService $service)
    {
    }

    public function handle(ChangeStudentProgramStatusCommand|Command $command): void
    {
        /** @var ChangeStudentProgramStatusCommand $m */
        $m = $command;
        $this->service->commit($m->student, $m->assignment, $m->token);
    }
}
