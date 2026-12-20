<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentPrimaryProgramService;

final readonly class SelectStudentPrimaryProgramCommandHandler implements CommandHandler
{
    public function __construct(private StudentPrimaryProgramService $service)
    {
    }

    public function handle(SelectStudentPrimaryProgramCommand|Command $command): void
    {
        /** @var SelectStudentPrimaryProgramCommand $m */
        $m = $command;
        $this->service->commit($m->student, $m->assignment, $m->token);
    }
}
