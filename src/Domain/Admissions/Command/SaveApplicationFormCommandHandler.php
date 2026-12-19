<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class SaveApplicationFormCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(SaveApplicationFormCommand|Command $command): void
    {
        /** @var SaveApplicationFormCommand $command */
        $this->forms->save(
            $command->form,
            $command->program,
            $command->name,
            $command->fields,
            $command->version,
            $command->academicLevel,
            $command->layout,
            $command->newForm,
        );
    }
}
