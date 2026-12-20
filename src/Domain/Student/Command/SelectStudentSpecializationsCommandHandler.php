<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class SelectStudentSpecializationsCommandHandler implements CommandHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(SelectStudentSpecializationsCommand|Command $command): void
    {
        /** @var SelectStudentSpecializationsCommand $command */
        $this->service->commit($command->student, $command->assignment, $command->token);
    }
}
