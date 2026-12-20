<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class ChangeStudentProgramCommandHandler implements CommandHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    public function handle(ChangeStudentProgramCommand|Command $command): void
    {
        /** @var ChangeStudentProgramCommand $m */
        $m = $command;
        $this->service->changeProgram($m->student, $m->token);
    }
}
