<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Course;
use Domain\Catalog\Service\CourseCloneService;

final readonly class CloneCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private CourseCloneService $clones,
    ) {
    }

    public function handle(CloneCourseCommand|Command $command): void
    {
        /** @var CloneCourseCommand $command */
        $this->clones->commit(
            $command->source,
            new Course($command->operation, $command->code, $command->title, $command->creditsMilli, false),
            $command->prerequisites,
            $command->revision,
        );
    }
}
