<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class SaveGradebookCalculationCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(SaveGradebookCalculationCommand|Command $command): void
    {
        /** @var SaveGradebookCalculationCommand $command */
        $c = $command;
        $this->gradebook->saveCalculation(
            $c->section,
            $c->mode,
            $c->weights,
            $c->revision,
            $c->categories,
            $c->gradePolicy,
            $c->gradePolicyScope,
        );
    }
}
