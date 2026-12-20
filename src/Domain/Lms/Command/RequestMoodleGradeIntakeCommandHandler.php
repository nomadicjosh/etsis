<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class RequestMoodleGradeIntakeCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    public function handle(RequestMoodleGradeIntakeCommand|Command $command): void
    {
        /** @var RequestMoodleGradeIntakeCommand $command */
        $this->grades->request($command->section, $command->request, $command->revision, $command->reason);
    }
}
