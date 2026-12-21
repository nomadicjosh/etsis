<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class RecordScoreCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(RecordScoreCommand|Command $command): void
    {
        /** @var RecordScoreCommand $command */
        $c = $command;
        $this->gradebook->score(
            $c->assignment,
            $c->student,
            $c->earnedHundredths,
            $c->version,
            $c->excused,
            $c->assignmentRevision,
            $c->enrollment,
        );
    }
}
