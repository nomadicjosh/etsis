<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class AssignStudentSpecializationRequirementsCommandHandler implements CommandHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(AssignStudentSpecializationRequirementsCommand|Command $command): void
    {
        /** @var AssignStudentSpecializationRequirementsCommand $command */
        $this->service->assignRequirements(
            $command->student,
            $command->assignment,
            $command->specialization,
            $command->token,
        );
    }
}
