<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class CancelMoodleGradeIntakeCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    public function handle(CancelMoodleGradeIntakeCommand|Command $command): void
    {
        /** @var CancelMoodleGradeIntakeCommand $command */
        $this->grades->cancel($command->section, $command->revision);
    }
}
