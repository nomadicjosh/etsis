<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class ClearMoodleGradeNoticeCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    public function handle(ClearMoodleGradeNoticeCommand|Command $command): void
    {
        /** @var ClearMoodleGradeNoticeCommand $command */
        $this->grades->notice($command->notice, $command->revision, $command->delete);
    }
}
