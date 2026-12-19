<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusService;

final readonly class DropOwnCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(DropOwnCourseCommand|Command $command): void
    {
        /** @var DropOwnCourseCommand $command */
        $this->campus->dropReviewed(
            $command->student,
            $command->section,
            $command->enrollment,
            $command->version,
            $command->operation,
            $command->revision,
            $command->effectiveOn,
        );
    }
}
