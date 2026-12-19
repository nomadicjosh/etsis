<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\EducationBackgroundService;

final readonly class ReviewEducationBackgroundCommandHandler implements CommandHandler
{
    public function __construct(
        private EducationBackgroundService $education,
    ) {
    }

    public function handle(ReviewEducationBackgroundCommand|Command $command): void
    {
        /** @var ReviewEducationBackgroundCommand $command */
        $this->education->review(
            $command->person,
            $command->entryKey,
            $command->status,
            $command->version,
            $command->feedback,
        );
    }
}
