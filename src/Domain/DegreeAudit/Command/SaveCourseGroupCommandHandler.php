<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** The service rejects a stale revision, replays an identical save and audits the change. */
final readonly class SaveCourseGroupCommandHandler implements CommandHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(SaveCourseGroupCommand|Command $command): void
    {
        /** @var SaveCourseGroupCommand $command */
        $this->groups->save($command->id, $command->revision, $command->definition);
    }
}
