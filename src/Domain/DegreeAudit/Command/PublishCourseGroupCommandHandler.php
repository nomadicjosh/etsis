<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\CourseGroupService;

/** Publication is idempotent per reviewed operation, appends one event at the expected version and is never edited. */
final readonly class PublishCourseGroupCommandHandler implements CommandHandler
{
    public function __construct(
        private CourseGroupService $groups,
    ) {
    }

    public function handle(PublishCourseGroupCommand|Command $command): void
    {
        /** @var PublishCourseGroupCommand $command */
        $this->groups->publish($command->id, $command->token);
    }
}
