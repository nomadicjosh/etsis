<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ClassificationService;

final readonly class AssignCourseClassificationsCommandHandler implements CommandHandler
{
    public function __construct(private ClassificationService $classifications)
    {
    }

    public function handle(AssignCourseClassificationsCommand|Command $command): void
    {
        /** @var AssignCourseClassificationsCommand $command */
        $this->classifications->assign(
            $command->course,
            $command->department,
            $command->academicLevel,
            $command->courseLevel,
            $command->revision,
        );
    }
}
