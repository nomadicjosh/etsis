<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CoursePrerequisiteService;

final readonly class SaveCoursePrerequisitesCommandHandler implements CommandHandler
{
    public function __construct(
        private CoursePrerequisiteService $prerequisites,
    ) {
    }

    public function handle(SaveCoursePrerequisitesCommand|Command $command): void
    {
        /** @var SaveCoursePrerequisitesCommand $command */
        $this->prerequisites->save(
            $command->course,
            $command->choices,
            $command->revision,
            $command->minimums,
            $command->gradePointsMilli,
            $command->corequisites,
            $command->minimumRequirements,
            $command->rule,
            $command->creditOrigin,
            $command->requirementCreditOrigins,
            $command->completionWindows,
            $command->equivalents,
        );
    }
}
