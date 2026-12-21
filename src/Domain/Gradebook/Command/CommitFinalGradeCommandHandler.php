<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class CommitFinalGradeCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(CommitFinalGradeCommand|Command $command): void
    {
        /** @var CommitFinalGradeCommand $command */
        $c = $command;
        $this->gradebook->commitFinalGrade($c->student, $c->section, $c->token);
    }
}
