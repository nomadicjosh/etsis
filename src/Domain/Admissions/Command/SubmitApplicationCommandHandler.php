<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class SubmitApplicationCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(SubmitApplicationCommand|Command $command): void
    {
        /** @var SubmitApplicationCommand $command */
        $this->forms->submit(
            $command->submission,
            $command->form,
            $command->person,
            $command->term,
            $command->answers,
            $command->program,
        );
    }
}
