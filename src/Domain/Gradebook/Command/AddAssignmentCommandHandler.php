<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Assignment;
use Domain\Gradebook\Service\GradebookService;

final readonly class AddAssignmentCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(AddAssignmentCommand|Command $command): void
    {
        /** @var AddAssignmentCommand $command */
        $c = $command;
        $this->gradebook->addAssignment(new Assignment(
            $c->id,
            $c->section,
            $c->title,
            $c->possibleHundredths,
            $c->dueOn,
            $c->bonusHundredths,
        ));
    }
}
