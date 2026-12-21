<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class EditAssignmentCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(EditAssignmentCommand|Command $command): void
    {
        /** @var EditAssignmentCommand $command */
        $c = $command;
        $this->gradebook->editAssignment(
            $c->id,
            $c->title,
            $c->possibleHundredths,
            $c->dueOn,
            $c->revision,
            $c->bonusHundredths,
        );
    }
}
