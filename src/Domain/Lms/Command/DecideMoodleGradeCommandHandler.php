<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class DecideMoodleGradeCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    public function handle(DecideMoodleGradeCommand|Command $command): void
    {
        /** @var DecideMoodleGradeCommand $command */
        $this->grades->confirm($command->section, $command->candidate, $command->token);
    }
}
