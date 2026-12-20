<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentProgramAssignmentService;

final readonly class AssignStudentProgramCommandHandler implements CommandHandler
{
    public function __construct(private StudentProgramAssignmentService $service)
    {
    }

    public function handle(AssignStudentProgramCommand|Command $command): void
    {
        /** @var AssignStudentProgramCommand $m */
        $m = $command;
        $this->service->commit($m->student, $m->token);
    }
}
