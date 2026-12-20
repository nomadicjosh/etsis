<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class AssignStudentRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(AssignStudentRequirementsCommand|Command $command): void
    {
        /** @var AssignStudentRequirementsCommand $command */
        $this->service->assign($command->student, $command->assignment, $command->token);
    }
}
