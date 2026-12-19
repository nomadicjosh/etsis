<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Creation is idempotent per id and definition and is audited. */
final readonly class CreateCourseGroupCommandHandler implements CommandHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(CreateCourseGroupCommand|Command $command): void
    {
        /** @var CreateCourseGroupCommand $command */
        $this->groups->create($command->id, $command->definition);
    }
}
